<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For agents: owners who ask what they charge, and the owner of each home they sell. */
final class AgentController
{
    public function __construct(private readonly Desk $desk, private readonly OwnerHomes $homes, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $all = $this->mine($user)->with(['card', 'agent:id,name'])->orderByRaw("status in ('asked') desc, leave_asked_at is not null desc")->orderByDesc('id')->limit(100)->get();
        $year = $this->mine($user)->where('created_at', '>=', now()->subYear());

        return Inertia::render('sellers/asks', [
            'chosen' => $request->integer('ask') ?: null, 'numbers' => ['waiting' => $all->where('status', 'asked')->count(), 'answered' => $all->where('status', 'answered')->count(), 'asked' => $year->clone()->count(), 'won' => $year->clone()->whereNotNull('chosen_at')->count()],
            'asks' => $all->map(fn (Ask $one): array => [
                'id' => $one->id, 'status' => $one->status, 'agent' => $one->agent_id === $user->id ? null : $one->agent->name, 'address' => $one->card->address(), 'category' => $one->card->category, 'beds' => $one->card->beds, 'baths' => $one->card->baths, 'cars' => $one->card->cars, 'land' => $one->card->land_m2, 'when' => $one->card->sell_when,
                // Once it is closed, the details of someone who chose another agent are not needed.
                'contact' => in_array($one->status, ['closed', 'no'], true) ? null : $one->contact, 'message' => $one->message, 'percent' => $one->percent, 'fixed' => $one->fixed, 'marketing' => $one->marketing, 'answer' => $one->answer, 'days' => $one->days, 'staysUntil' => $one->stays_until?->toDateString(), 'leave' => $one->leave_asked_at === null ? null : $one->leave_reason, 'reason' => $one->status === 'ended' ? $one->leave_reason : null, 'home' => $one->status === 'chosen' ? $one->listing_id : null, 'at' => $one->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $ask = $this->find($user, $id);
        $input = $request->validate([
            'way' => ['required', Rule::in(['percent', 'fixed'])], 'percent' => ['nullable', 'required_if:way,percent', 'numeric', 'min:0.1', 'max:10'], 'fixed' => ['nullable', 'required_if:way,fixed', 'integer', 'min:1', 'max:1000000'], 'marketing' => ['required', 'integer', 'min:0', 'max:1000000'], 'days' => ['required', 'integer', 'min:0', 'max:180'], 'answer' => ['nullable', 'string', 'max:1000'],
        ], ['percent.required_if' => 'Type your part, such as 2.0.', 'fixed.required_if' => 'Type the amount.', 'marketing.required' => 'Type 0 when there is none.', 'days.required' => 'Type the days, or 0.', 'percent.max' => 'Type a percent, such as 2.0.']);
        $this->desk->answer($ask, ['percent' => $input['way'] === 'percent' ? (float) $input['percent'] : null, 'fixed' => $input['way'] === 'fixed' ? (int) $input['fixed'] : null, 'marketing' => (int) $input['marketing'], 'days' => (int) $input['days'], 'answer' => $input['answer'] ?? null]);

        return back()->with('message', 'Sent. The owner sees it now.');
    }

    public function refuse(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->desk->refuse($this->find($user, $id), $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null);

        return back()->with('message', 'We told the owner kindly.');
    }

    /** Answers a seller who wants to go, or ends it as the agent. */
    public function release(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        $this->desk->release($this->find($user, $id), (bool) $input['ok'], $input['reason'] ?? null, $user);

        return back()->with('message', $input['ok'] ? 'It has ended.' : 'We told the owner.');
    }

    /** What the page of a listing shows about its owner. */
    public function owner(#[CurrentUser] User $user, OpenTimes $times, int $id): JsonResponse
    {
        $home = $this->home($user, $times, $id);
        $extra = DB::table('seller_homes')->where('listing_id', $id)->first();
        $sellers = Seller::query()->with('user:id,name,email')->where('listing_id', $id)->whereIn('status', ['invited', 'active'])->orderBy('id')->get();

        return response()->json([
            'sellers' => $sellers->map(fn (Seller $one): array => ['id' => $one->id, 'name' => $one->user?->name, 'email' => $one->user->email ?? $one->email, 'isActive' => $one->status === 'active']), 'reads' => (bool) ($extra->may_read ?? false), 'note' => $extra?->note,
            'canPay' => $home->isDraft && $home->needsPackage && $sellers->contains('status', 'active'), 'ready' => $home->missing === [], 'asked' => $home->payBy !== null, 'report' => Report::query()->where('listing_id', $id)->orderByDesc('week')->first()?->week->toDateString(),
        ]);
    }

    public function invite(#[CurrentUser] User $user, OpenTimes $times, Request $request, Messenger $messenger, Audit $audit, int $id): JsonResponse
    {
        $home = $this->home($user, $times, $id);
        $email = Str::lower((string) $request->validate(['email' => ['required', 'email:rfc,filter', 'max:190']], ['email.required' => 'Type their email.', 'email.email' => 'Type a full email address.'])['email']);
        $here = Seller::query()->with('user:id,email')->where('listing_id', $id)->whereIn('status', ['invited', 'active'])->get();
        $wrong = match (true) {
            $email === Str::lower($user->email) => 'This is you.', $here->contains(fn (Seller $one): bool => $one->status === 'active' && $one->user?->email === $email) => 'They follow this home already.', $here->where('email', '<>', $email)->count() >= 6 => 'A home can have 6 sellers.', default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['email' => $wrong]);
        $token = Str::random(40);
        $one = $here->first(fn (Seller $some): bool => $some->status === 'invited' && $some->email === $email) ?? new Seller(['listing_id' => $id, 'email' => $email, 'status' => 'invited']);
        $one->forceFill(['token' => $token, 'invited_by' => $user->id, 'created_at' => now()])->save();
        $messenger->email($email, new Letter("Follow the sale of {$home->address}", 'Follow your home, live', 'there', ["{$user->name} sells {$home->address} and invites you to follow it on Social Real Estate.", 'You see how many people look, ask and visit, and you get a short report each Monday. It is free.'], button: 'See my home', link: url("/sell/join/{$token}"), note: "Do you not know {$user->name}? Then do nothing. The invitation ends after 30 days.", key: 'sellers.invite'));
        $audit->record('seller.invited', "listing:{$id}");

        return $this->owner($user, $times, $id);
    }

    public function remove(#[CurrentUser] User $user, OpenTimes $times, Conversations $talks, int $id, int $seller): JsonResponse
    {
        $this->home($user, $times, $id);
        $one = Seller::query()->where('listing_id', $id)->findOrFail($seller);
        // The seller chose this agent here, so they part in the proper way.
        abort_if($one->user_id !== null && Ask::query()->where(['listing_id' => $id, 'user_id' => $one->user_id, 'status' => 'chosen'])->exists(), 409, 'They chose you as their agent. End that under Sellers.');
        $one->user_id === null ? $one->delete() : $one->update(['status' => 'ended']);
        $one->user_id === null || $talks->closeTo($id, $one->user_id);

        return $this->owner($user, $times, $id);
    }

    public function settings(#[CurrentUser] User $user, OpenTimes $times, Request $request, Conversations $talks, int $id): JsonResponse
    {
        $this->home($user, $times, $id);
        $input = $request->validate(['reads' => ['sometimes', 'boolean'], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']]);
        $change = [...(array_key_exists('reads', $input) ? ['may_read' => (bool) $input['reads']] : []), ...(array_key_exists('note', $input) ? ['note' => $input['note'], 'note_by' => $user->id, 'note_at' => now()] : [])];
        $change === [] || DB::table('seller_homes')->updateOrInsert(['listing_id' => $id], $change);
        ($change['may_read'] ?? true) || $talks->closeTo($id);

        return $this->owner($user, $times, $id);
    }

    /** A coupon in one sentence: the seller pays for the package, and the home goes live. */
    public function pay(#[CurrentUser] User $user, OpenTimes $times, Request $request, int $id): JsonResponse
    {
        $home = $this->home($user, $times, $id);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $seller = Seller::query()->where(['listing_id' => $id, 'status' => 'active'])->whereNotNull('user_id')->orderBy('id')->first();

        if ($on) {
            $wrong = match (true) {
                $seller === null => 'Invite the owner first.', ! $home->isDraft || ! $home->needsPackage => 'This home does not need a package now.', $home->missing !== [] => 'Still needed: '.implode('; ', $home->missing).'.', default => null,
            };
            $wrong === null || throw ValidationException::withMessages(['pay' => $wrong]);
        }

        $payer = $on ? Seller::query()->where(['listing_id' => $id, 'status' => 'active'])->whereNotNull('user_id')->orderBy('id')->value('user_id') : null;
        $this->homes->askToPay($id, $payer);
        $payer === null || $this->desk->tell($payer, "seller-pay.{$id}.".now()->getTimestamp(), 'Your home is ready to go live', $home->address, "/publish?homes={$id}", ["{$user->name} has {$home->address} ready.", 'Choose a package and pay for it, and the home goes live at once. You see the whole price first.'], 'Choose a package');

        return $this->owner($user, $times, $id);
    }

    private function home(User $user, OpenTimes $times, int $id): SoldHome
    {
        $home = $times->mayRun($user, $this->current->get(), $id) ? ($this->homes->of([$id])[$id] ?? null) : null;

        return $home === null || $home->byOwner ? abort(404) : $home;
    }

    /** @return Builder<Ask> */
    private function mine(User $user): Builder
    {
        $role = $this->current->get();
        $agency = in_array($role?->role, [Role::Agency, Role::Staff], true) ? $role->agencyId : null;

        return Ask::query()->where(fn (Builder $any) => $any->where('agent_id', $user->id)->when($agency !== null, fn (Builder $all) => $all->orWhere('agency_id', $agency)));
    }

    private function find(User $user, int $id): Ask
    {
        return $this->mine($user)->with(['card', 'agent'])->findOrFail($id);
    }
}
