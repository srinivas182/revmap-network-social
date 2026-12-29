<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Payouts\Contracts\OrganisationPayouts;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For the managers of a group: its page, its people and its money. */
final class GroupController
{
    private const RULES = 'You write a short text for the public page of an Australian community group that raises money. Say who they are, what they raise money for, and what it changes, in plain, warm English. Use only the facts given. Never invent a number, a result, a person or a promise, and never say that a gift is tax deductible. No emojis. 50 to 90 words, in two short paragraphs. Output only the text.';

    public function __construct(private readonly Accounts $accounts, private readonly Desk $desk, private readonly OrganisationPayouts $payouts, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user, Request $request, Ledger $ledger, ShareTrail $trail, HomeLists $lists, FileStore $files, AiDesk $ai, Memberships $memberships): Response
    {
        $this->accounts->open($user);
        $all = $this->mine($user)->orderBy('id')->get();
        $group = $all->firstWhere('id', (int) $request->query('id')) ?? $all->first();

        if ($group === null) {
            return Inertia::render('groups/none', ['checked' => $memberships->group($user) !== null, 'supports' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'slug' => Str::slug($one['name'])."-{$one['id']}"], $this->accounts->of($user))]);
        }

        $sums = $ledger->of($group->account_id);
        $numbers = $trail->numbers($group->account_id);
        $helpers = $trail->helpers($group->account_id);
        $people = $group->people()->with('user:id,name,email')->orderBy('id')->get();
        $money = $this->features->enabled('module.payouts', $user);

        return Inertia::render('groups/mine', [
            'groups' => $all->map(fn (Group $one): array => ['id' => $one->id, 'name' => $one->name]),
            'group' => ['id' => $group->id, 'name' => $group->name, 'legal' => $group->legal_name, 'abn' => $group->abn, 'status' => $group->status, 'slug' => $group->slug(), 'reason' => $group->reason, 'sent' => $group->sent_at !== null, 'form' => $this->form($group, $files)],
            'raised' => $ledger->earned($group->account_id), 'gifts' => ['given' => (int) Gift::query()->where('group_id', $group->id)->sum('given'), 'homes' => Gift::query()->where(['group_id' => $group->id, 'status' => 'given'])->count(), 'coming' => Gift::query()->where('group_id', $group->id)->whereIn('status', ['chosen', 'pending'])->count()], 'available' => $sums['ready'], 'pending' => $sums['pending'] + $sums['check'], 'leaving' => $sums['leaving'], 'rows' => array_slice($ledger->recent($group->account_id), 0, 20),
            'steps' => $numbers['steps'], 'links' => $numbers['links'], 'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => $numbers['days'][$day] ?? 0], range(27, 0)),
            'managers' => $people->where('role', 'manager')->map(fn (Person $one): array => ['id' => $one->id, 'name' => $one->user->name ?? null, 'email' => $one->user->email ?? $one->email, 'invited' => $one->status === 'invited', 'isMe' => $one->user_id === $user->id])->values(),
            'supporters' => $people->where('role', 'supporter')->map(fn (Person $one): array => ['id' => $one->id, 'name' => $one->user->name ?? 'Someone', 'links' => $helpers[$one->user_id]['links'] ?? 0, 'people' => $helpers[$one->user_id]['people'] ?? 0, 'since' => $one->since?->toIso8601String()])->sortByDesc('people')->values()->take(100),
            'asks' => $this->asks($group, $user), 'payout' => $money ? $this->payouts->view($group->account) : null, 'homes' => array_slice($lists->some($trail->homes($group->account_id, 6)), 0, 4), 'ai' => $ai->offer($user, null),
        ]);
    }

    public function page(#[CurrentUser] User $user, Request $request, PictureMaker $pictures, int $id): RedirectResponse
    {
        $group = $this->find($user, $id);
        $input = $request->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'cause' => ['required', 'string', 'min:30', 'max:1500'], 'aim' => ['nullable', 'string', 'max:80'], 'goal' => ['nullable', 'integer', 'min:50', 'max:10000000'], 'suburb' => ['nullable', 'string', 'max:80'], 'give' => ['nullable', 'url:https', 'max:250'], 'picture' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:15360']], ['name.required' => 'Type the name.', 'cause.required' => 'Tell people what you raise money for.', 'cause.min' => 'Tell a little more.', 'goal.min' => 'A goal is $50 or more.']);
        $file = $request->file('picture');

        try {
            $picture = $file instanceof UploadedFile ? $pictures->make("people/group-{$group->id}", (string) $file->get(), ['s' => 480, 'm' => 1400]) : ($group->draft['picture'] ?? $group->page['picture'] ?? null);
        } catch (BadPicture $bad) {
            throw ValidationException::withMessages(['picture' => $bad->getMessage()]);
        }

        $group->update(['draft' => ['name' => trim($input['name']), 'cause' => trim($input['cause']), 'aim' => $input['aim'] ?? null, 'goal' => isset($input['goal']) ? (int) $input['goal'] * 100 : null, 'suburb' => $input['suburb'] ?? null, 'give' => $input['give'] ?? null, 'picture' => $picture], 'sent_at' => now(), 'sent_by' => $user->id, 'reason' => null]);

        return back()->with('message', $group->isLive() ? 'Sent. Your page stays as it is until a person at SRE agrees.' : 'Sent. A person at SRE looks at it, and you hear from us soon.');
    }

    public function words(#[CurrentUser] User $user, Request $request, AiDesk $desk, int $id): JsonResponse
    {
        $group = $this->find($user, $id);
        $input = $request->validate(['cause' => ['required', 'string', 'min:10', 'max:1500'], 'aim' => ['nullable', 'string', 'max:80'], 'suburb' => ['nullable', 'string', 'max:80']], ['cause.required' => 'Type a few words first, such as: new lights for the oval.', 'cause.min' => 'Type a few words more.']);
        $reply = $desk->ask($user, null, Task::ProfileDraft, self::RULES, implode("\n", array_filter(["Group: {$group->name}", isset($input['suburb']) ? "Place: {$input['suburb']}" : null, isset($input['aim']) ? "Raises money for: {$input['aim']}" : null, "What they wrote: {$input['cause']}"])), 140);

        return response()->json(['text' => $reply->text === null ? null : trim($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    public function invite(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $group = $this->find($user, $id);
        $email = Str::lower((string) $request->validate(['email' => ['required', 'email:rfc,filter', 'max:255']], ['email.required' => 'Type their email.', 'email.email' => 'Type a full email address.'])['email']);
        $managers = $this->desk->managers($group);
        $wrong = match (true) {
            $managers->contains(fn (Person $one): bool => $one->user?->email === $email) => 'They are already a manager.', $group->people()->where('role', 'manager')->count() >= 8 => 'A group can have 8 managers.', default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['email' => $wrong]);

        // The first other manager comes by one invitation. After that, two must agree on who joins.
        if ($managers->count() > 1) {
            $this->desk->ask($group, $user, 'add', "Invite {$email} as a manager", ['email' => $email]);

            return back()->with('message', 'Another manager must agree first. We told them.');
        }

        $this->desk->invite($group, $email, $user->id);

        return back()->with('message', "We sent an invitation to {$email}.");
    }

    /** Takes back an invitation, lets a supporter go, or asks to remove a manager. */
    public function drop(#[CurrentUser] User $user, int $id, int $person): RedirectResponse
    {
        $group = $this->find($user, $id);
        $one = $group->people()->with('user')->findOrFail($person);

        if ($one->role === 'manager' && $one->status === 'active') {
            abort_if($one->user_id === $user->id, 409, 'Ask another manager to remove you.');
            $this->desk->ask($group, $user, 'remove', 'Remove '.($one->user->name ?? 'a manager').' as a manager', ['person' => $one->id]);

            return back()->with('message', 'Another manager must agree first. We told them.');
        }

        $one->delete();

        return back()->with('message', 'Done.');
    }

    public function sum(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $group = $this->find($user, $id);

        return response()->json($this->payouts->sum($group->account, (int) $request->validate(['cents' => ['required', 'integer', 'min:1', 'max:100000000']])['cents']) ?? abort(404));
    }

    public function pay(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $group = $this->money($user, $id);
        $cents = (int) $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:100000000']], ['amount.required' => 'Type an amount.'])['amount'];
        $this->desk->ask($group, $user, 'pay', 'Move '.$this->payouts->check($group->account, $cents), ['cents' => $cents]);

        return back()->with('message', 'Another manager must agree. We told them.');
    }

    public function bank(#[CurrentUser] User $user, int $id): Response
    {
        $group = $this->money($user, $id);

        return Inertia::render('groups/bank', ['group' => ['id' => $group->id, 'name' => $group->name, 'legal' => $group->legal_name, 'abn' => $group->abn], 'words' => $this->payouts->words($group->abn), 'me' => $user->name, 'days' => $this->payouts->view($group->account)['days'], 'states' => ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT']]);
    }

    public function saveBank(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $group = $this->money($user, $id);
        $input = $this->payouts->read($request, ['name' => $group->legal_name, 'abn' => $group->abn]);
        $this->desk->ask($group, $user, 'bank', "Pay the group to the account of {$input['holder']}, ending in ".mb_substr((string) preg_replace('/\D/', '', (string) $input['number']), -3), $input);

        return redirect("/group?id={$group->id}")->with('message', 'Another manager must agree. We told them.');
    }

    public function decide(#[CurrentUser] User $user, Request $request, int $id, int $ask): RedirectResponse
    {
        $group = $this->find($user, $id);
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        $this->desk->decide(Ask::query()->where('group_id', $group->id)->findOrFail($ask), $group->load('account'), $user, (bool) $input['ok'], $input['reason'] ?? null);

        return back()->with('message', $input['ok'] ? 'Agreed.' : 'You said no. Nothing changes.');
    }

    public function paper(#[CurrentUser] User $user, int $id, int $paper): HttpResponse
    {
        return $this->payouts->paper($this->money($user, $id)->account, $paper);
    }

    public function invitation(#[CurrentUser] User $user, string $token): Response
    {
        $one = $this->invited($token);

        return Inertia::render('groups/join', ['token' => $token, 'name' => $one->group->name, 'email' => $one->email, 'isMine' => $one->email === Str::lower($user->email), 'me' => $user->email]);
    }

    public function join(#[CurrentUser] User $user, string $token): RedirectResponse
    {
        $one = $this->invited($token);
        abort_unless($one->email === Str::lower($user->email), 403, 'This invitation is for another email.');
        // Someone who supports the group already becomes its manager.
        $one->group->people()->where('user_id', $user->id)->delete();
        $one->update(['user_id' => $user->id, 'status' => 'active', 'token' => null, 'since' => now()]);
        $this->desk->joined($one->group, $user);

        return redirect("/group?id={$one->group_id}")->with('message', "You look after {$one->group->name} now.");
    }

    private function invited(string $token): Person
    {
        return Person::query()->with('group')->where(['token' => $token, 'status' => 'invited'])->where('updated_at', '>', now()->subDays(14))->firstOrFail();
    }

    /** @return Builder<Group> */
    private function mine(User $user): Builder
    {
        return Group::query()->with('account')->whereHas('people', fn (Builder $one) => $one->where(['user_id' => $user->id, 'role' => 'manager', 'status' => 'active']));
    }

    private function find(User $user, int $id): Group
    {
        return $this->mine($user)->findOrFail($id);
    }

    private function money(User $user, int $id): Group
    {
        abort_unless($this->features->enabled('module.payouts', $user), 404);

        return $this->find($user, $id);
    }

    /** @return array<string, mixed> what the form starts with: what waits, or what people see now */
    private function form(Group $group, FileStore $files): array
    {
        $now = $group->draft ?? ['name' => $group->name, ...($group->page ?? ['cause' => '', 'aim' => null, 'goal' => null, 'suburb' => null, 'give' => null, 'picture' => null])];

        return [...$now, 'goal' => $now['goal'] === null ? null : intdiv($now['goal'], 100), 'picture' => $now['picture'] === null ? null : $files->url($now['picture']['place'], "{$now['picture']['path']}-s.webp")];
    }

    /** @return list<array<string, mixed>> */
    private function asks(Group $group, User $user): array
    {
        $all = Ask::query()->where('group_id', $group->id)->orderByRaw("status = 'waiting' desc")->orderByDesc('id')->limit(12)->get();
        $names = User::query()->whereKey($all->pluck('asked_by')->merge($all->pluck('decided_by'))->filter()->unique())->pluck('name', 'id');

        return array_values($all->map(fn (Ask $one): array => ['id' => $one->id, 'kind' => $one->kind, 'words' => $one->words, 'status' => $one->status, 'by' => $names[$one->asked_by] ?? 'Someone', 'decider' => $names[$one->decided_by ?? 0] ?? null, 'reason' => $one->reason, 'isMine' => $one->asked_by === $user->id, 'at' => $one->created_at->toIso8601String()])->all());
    }
}
