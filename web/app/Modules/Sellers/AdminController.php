<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: papers of owners, and where people may sell without an agent. */
final class AdminController
{
    public function index(): Response
    {
        $proofs = Proof::query()->with('card.user:id,name')->orderByRaw("status = 'waiting' desc")->orderByRaw("case when status = 'waiting' then created_at end")->orderByDesc('decided_at')->limit(100)->get();
        $monday = CarbonImmutable::today()->startOfWeek()->subWeek()->toDateString();

        return Inertia::render('sellers/admin', [
            'proofs' => $proofs->map(fn (Proof $one): array => ['id' => $one->id, 'address' => $one->card->address(), 'name' => $one->card->user->name, 'status' => $one->status, 'at' => $one->created_at->toIso8601String()]),
            'numbers' => ['waiting' => Proof::query()->where('status', 'waiting')->count(), 'cards' => Card::query()->count(), 'alone' => Card::query()->where('way', 'alone')->whereNotNull('listing_id')->count(), 'agent' => Card::query()->where('way', 'agent')->count(), 'follow' => Seller::query()->where('status', 'active')->count(), 'reports' => (int) Report::query()->where('week', $monday)->sum('sent')],
            'steps' => ['cards' => Card::query()->count(), 'proved' => Proof::query()->where('status', 'ok')->distinct()->count('card_id'), 'asked' => Ask::query()->distinct()->count('card_id'), 'answered' => Ask::query()->whereNotNull('answered_at')->distinct()->count('card_id'), 'chosen' => Ask::query()->whereNotNull('chosen_at')->distinct()->count('card_id') + Card::query()->where('way', 'alone')->count()],
            'states' => StateRule::query()->orderBy('state')->get()->map(fn (StateRule $one): array => ['state' => $one->state, 'isOpen' => $one->is_open, 'before' => $one->before, 'later' => $one->later, 'link' => $one->link, 'lawyer' => $one->lawyer, 'lawyerOn' => $one->lawyer_on?->toDateString(), 'version' => $one->version]),
        ]);
    }

    public function show(#[CurrentUser] User $user, OwnerHomes $homes, int $id): Response
    {
        $proof = Proof::query()->with('card.user')->findOrFail($id);
        $card = $proof->card;
        $others = Proof::query()->where('status', 'ok')->where('card_id', '<>', $card->id)->whereHas('card', fn (Builder $one) => $one->whereRaw('lower(street) = ? and lower(suburb) = ?', [Str::lower($card->street), Str::lower($card->suburb)])->where(['street_number' => $card->street_number, 'postcode' => $card->postcode])->whereRaw("coalesce(unit, '') = ?", [(string) $card->unit]))->count();
        $names = fn (string $words): array => array_values(array_filter((array) preg_split('/[^\pL]+/u', Str::lower($words)), fn (string|false $one): bool => strlen((string) $one) > 1));

        return Inertia::render('sellers/check', [
            'proof' => ['id' => $proof->id, 'status' => $proof->status, 'relation' => Proof::RELATIONS[$proof->relation] ?? $proof->relation, 'words' => $proof->signed_words, 'signedBy' => $proof->signed_by, 'reason' => $proof->reason, 'at' => $proof->created_at->toIso8601String(), 'files' => $proof->files_gone_at === null ? array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size']], $proof->files) : [], 'gone' => $proof->files_gone_at !== null],
            'card' => ['address' => $card->address(), 'category' => $card->category, 'beds' => $card->beds, 'land' => $card->land_m2], 'person' => ['name' => $card->user->name, 'email' => $card->user->email, 'since' => $card->user->created_at->toIso8601String(), 'phone' => $card->user->phone_verified_at !== null],
            // After a yes nobody needs the question any more.
            'doubts' => $proof->status !== 'waiting' ? [] : array_values(array_filter([
                $others > 0 ? 'Another member has shown papers for the same address.' : null, $homes->twin($card->only(Card::HOME), $card->listing_id) ? 'This home is on SRE now, with someone else.' : null, array_intersect($names($proof->signed_by), $names($card->user->name)) === [] ? 'The name they signed with is not the name of the account.' : null,
            ])),
            'isMine' => $proof->user_id === $user->id, 'mayReopen' => $proof->status === 'ok' && $proof->files_gone_at === null && ! $this->isListed($card, $homes),
        ]);
    }

    public function file(Papers $papers, Audit $audit, int $id, int $at): HttpResponse
    {
        $proof = Proof::query()->findOrFail($id);
        $audit->record('seller.paper-opened', "proof:{$proof->id}");

        return $papers->open($proof, $at);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Desk $desk, Audit $audit, int $id): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['required_if:ok,false', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Tell them what we need.']);

        DB::transaction(function () use ($user, $input, $desk, $audit, $id): void {
            $proof = Proof::query()->with('card')->where('status', 'waiting')->lockForUpdate()->findOrFail($id);
            abort_if($proof->user_id === $user->id, 403, 'This is your own home. Another person must look.');
            $proof->update(['status' => $input['ok'] ? 'ok' : 'refused', 'reason' => $input['ok'] ? null : $input['reason'], 'decided_by' => $user->id, 'decided_at' => now()]);
            $audit->record($input['ok'] ? 'seller.proof-ok' : 'seller.proof-refused', "proof:{$proof->id}", reason: $input['reason'] ?? null);
            $desk->tell($proof->user_id, "seller-proof.{$proof->id}", $input['ok'] ? 'Your home is checked' : 'We need another paper', $proof->card->address(), "/sell/cards/{$proof->card_id}", $input['ok'] ? ["We saw that you may sell {$proof->card->address()}.", 'Now choose: an agent, or by yourself where that is open.'] : ["We could not check {$proof->card->address()} yet.", (string) $input['reason']], $input['ok'] ? 'Choose' : 'Send it');
        });

        return redirect('/admin/sellers')->with('message', 'Saved. The owner hears from us.');
    }

    private function isListed(Card $card, OwnerHomes $homes): bool
    {
        $home = $card->listing_id === null ? null : ($homes->of([$card->listing_id])[$card->listing_id] ?? null);

        return $home !== null && ($home->isLive || $home->isEnded);
    }

    /** A yes too early, before the home is on the site: the papers wait for a person again. */
    public function reopen(Request $request, OwnerHomes $homes, Audit $audit, int $id): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'Write why.'])['reason'];
        $proof = Proof::query()->with('card')->where('status', 'ok')->whereNull('files_gone_at')->findOrFail($id);
        abort_if($this->isListed($proof->card, $homes), 409, 'The home is on the site already. Take it off first.');
        $proof->update(['status' => 'waiting', 'decided_by' => null, 'decided_at' => null]);
        $audit->record('seller.proof-reopened', "proof:{$proof->id}", reason: $reason);

        return back()->with('message', 'Open again. Look at the papers, and decide.');
    }

    /** Opens a state only with the name of the lawyer who read its steps. New words ask every owner to tick again. */
    public function state(Request $request, Audit $audit, string $state): RedirectResponse
    {
        $rule = StateRule::query()->findOrFail($state);
        $input = $request->validate(['is_open' => ['required', 'boolean'], 'before' => ['required', 'array', 'min:1', 'max:8'], 'before.*' => ['required', 'string', 'max:300'], 'later' => ['array', 'max:8'], 'later.*' => ['required', 'string', 'max:300'], 'link' => ['nullable', 'url:https', 'max:250'], 'lawyer' => ['nullable', 'required_if:is_open,true', 'string', 'min:3', 'max:120'], 'lawyer_on' => ['nullable', 'required_if:is_open,true', 'date_format:Y-m-d', 'before_or_equal:today']], ['lawyer.required_if' => 'Type the name of the lawyer who read these steps.', 'lawyer_on.required_if' => 'Choose the day they read it.', 'before.required' => 'Write one step or more.']);
        $isNew = array_values($input['before']) !== $rule->before;

        if ($isNew && $input['is_open'] && $rule->lawyer_on !== null && $rule->lawyer_on->toDateString() === $input['lawyer_on'] && $rule->lawyer === $input['lawyer'] && $rule->is_open) {
            throw ValidationException::withMessages(['lawyer_on' => 'The steps changed, so the lawyer must read them again.']);
        }

        $before = $rule->only(['is_open', 'before', 'later', 'lawyer']);
        $rule->update([...$input, 'before' => array_values($input['before']), 'later' => array_values($input['later'] ?? []), 'version' => $rule->version + ($isNew ? 1 : 0)]);
        $audit->record('seller.state-changed', "state:{$state}", before: $before, after: $rule->only(['is_open', 'before', 'later', 'lawyer']));

        return back()->with('message', $rule->is_open ? "{$state} is open." : "{$state} is closed. Homes that are live stay.");
    }
}
