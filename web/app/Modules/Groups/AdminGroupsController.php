<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\BusinessRegister;
use App\Platform\Audit\Audit;
use App\Platform\Support\Sheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** For SRE: look at a page before the public sees it, and stop a group when something is wrong. */
final class AdminGroupsController
{
    public function __construct(private readonly Ledger $ledger, private readonly FileStore $files, private readonly Audit $audit, private readonly Notifier $notifier) {}

    public function index(): Response
    {
        $all = Group::query()->withCount(['people as managers' => fn (Builder $one) => $one->where(['role' => 'manager', 'status' => 'active']), 'people as supporters' => fn (Builder $one) => $one->where(['role' => 'supporter', 'status' => 'active'])])->orderByRaw('sent_at is null')->orderBy('sent_at')->orderByDesc('id')->limit(200)->get();
        $rows = $all->map(fn (Group $one): array => ['id' => $one->id, 'name' => $one->name, 'status' => $one->status, 'waits' => $one->sent_at !== null, 'managers' => (int) $one->getAttribute('managers'), 'supporters' => (int) $one->getAttribute('supporters'), 'raised' => $this->ledger->earned($one->account_id)]);

        return Inertia::render('groups/admin', ['groups' => $rows, 'numbers' => ['live' => $all->where('status', 'live')->count(), 'waits' => $all->whereNotNull('sent_at')->count(), 'supporters' => (int) $rows->sum('supporters'), 'raised' => (int) $rows->sum('raised')], 'gifts' => ['homes' => Gift::query()->where('status', 'given')->count(), 'given' => (int) Gift::query()->sum('given'), 'pending' => (int) Gift::query()->where('status', 'pending')->sum('promised'), 'chosen' => Gift::query()->where('status', 'chosen')->count()]]);
    }

    /** SRE adds a charity. Nobody sees it before two people from the charity said yes and sent its page. */
    public function store(#[CurrentUser] User $user, Request $request, BusinessRegister $register, Desk $desk): RedirectResponse
    {
        $input = $request->validate([
            'legal' => ['required', 'string', 'min:3', 'max:200'], 'abn' => ['required', 'string'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'cause' => ['required', 'string', 'min:30', 'max:1500'], 'aim' => ['nullable', 'string', 'max:80'], 'suburb' => ['nullable', 'string', 'max:80'], 'give' => ['nullable', 'url:https', 'max:250'],
            'first' => ['required', 'email:rfc,filter', 'max:190'], 'second' => ['required', 'email:rfc,filter', 'max:190', 'different:first'],
        ], ['cause.min' => 'Tell a little more.', 'second.different' => 'Two different people must look after it.', 'first.required' => 'Type the email of the first manager.', 'second.required' => 'Type the email of the second manager.']);
        $abn = $register->tidy($input['abn']) ?? throw ValidationException::withMessages(['abn' => 'That is not a valid ABN. Check the 11 numbers.']);
        $found = $register->look($abn);
        $wrong = match (true) {
            Group::query()->where('abn', $abn)->exists() => 'This group is here already.', $found !== null && ! ($found['found'] && $found['active']) => 'The register says that this ABN is not active.', default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['abn' => $wrong]);

        $group = DB::transaction(function () use ($input, $abn, $found): Group {
            $legal = $found['name'] ?? $input['legal'];
            $account = new User(['name' => $legal, 'email' => 'group-'.Str::lower(Str::random(16)).Accounts::DOMAIN]);
            $account->forceFill(['is_group' => true])->save();

            return Group::query()->create(['account_id' => $account->id, 'legal_name' => $legal, 'abn' => $abn, 'name' => $input['name'], 'by_sre' => true, 'draft' => ['name' => $input['name'], 'cause' => $input['cause'], 'aim' => $input['aim'] ?? null, 'goal' => null, 'suburb' => $input['suburb'] ?? null, 'give' => $input['give'] ?? null, 'picture' => null]]);
        });

        foreach (['first', 'second'] as $one) {
            $desk->invite($group, Str::lower($input[$one]), $user->id);
        }

        $this->audit->record('group.added', "group:{$group->id}", after: ['name' => $group->name, 'abn' => $abn]);

        return redirect("/admin/groups/{$group->id}")->with('message', 'Added. Both managers got an invitation. The page goes live after they said yes and sent it.');
    }

    /** What sold homes gave and will give, for Excel. */
    public function gifts(): StreamedResponse
    {
        return Sheet::download('gifts-from-sold-homes.csv', ['Home', 'Group', 'ABN', 'Now', 'Promised', 'Given', 'Sold on', 'Given on'], Gift::query()->with('group')->orderBy('created_at')->lazy()->map(fn (Gift $one): array => [$one->listing_id, $one->group->name, $one->group->abn, $one->status, $one->promised / 100, $one->given / 100, $one->sold_at?->toDateString(), $one->given_at?->toDateString()]));
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $group = Group::query()->with('people.user:id,name,email')->findOrFail($id);
        $view = fn (?array $page): ?array => $page === null ? null : [...$page, 'picture' => $page['picture'] === null ? null : $this->files->url($page['picture']['place'], "{$page['picture']['path']}-m.webp")];

        return Inertia::render('groups/check', [
            'group' => ['id' => $group->id, 'name' => $group->name, 'legal' => $group->legal_name, 'abn' => $group->abn, 'status' => $group->status, 'slug' => $group->slug(), 'raised' => $this->ledger->earned($group->account_id), 'reason' => $group->reason],
            'draft' => $group->sent_at === null ? null : $view($group->draft), 'page' => $view($group->page), 'isMine' => $group->people->contains(fn (Person $one): bool => $one->user_id === $user->id),
            'managers' => $group->people->where('role', 'manager')->map(fn (Person $one): array => ['name' => $one->user->name ?? null, 'email' => $one->user->email ?? $one->email, 'invited' => $one->status === 'invited', 'since' => $one->since?->toIso8601String()])->values(),
        ]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $group = Group::query()->with('account')->whereNotNull('sent_at')->findOrFail($id);
        abort_if($group->people()->where('user_id', $user->id)->exists(), 403, 'You belong to this group. Another person must look.');
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['required_if:ok,false', 'nullable', 'string', 'min:5', 'max:300']], ['reason.required_if' => 'Tell them what to change.']);
        $draft = $group->draft;

        if ($input['ok'] && $group->by_sre && $group->people()->where(['role' => 'manager', 'status' => 'active'])->count() < 2) {
            throw ValidationException::withMessages(['reason' => 'Two managers must say yes first.']);
        }

        if ($input['ok'] && $draft !== null) {
            $group->update(['page' => Arr::except($draft, 'name'), 'name' => $draft['name'], 'draft' => null, 'sent_at' => null, 'reason' => null, 'status' => $group->status === 'draft' ? 'live' : $group->status, 'live_at' => $group->live_at ?? now()]);
            $group->account->update(['name' => $draft['name']]);
        } else {
            $group->update(['sent_at' => null, 'reason' => $input['reason']]);
        }

        $this->audit->record($input['ok'] ? 'group.page-ok' : 'group.page-refused', "group:{$group->id}", reason: $input['reason'] ?? null);
        $this->notifier->tell($group->account, new Alert(AlertKind::Group, 'page.'.now()->getTimestamp(), $input['ok'] ? 'Your page is live' : 'Please change your page', $input['ok'] ? 'Share it with your members, so they can help.' : $input['reason'], '/group', new Letter($input['ok'] ? "The page of {$group->name} is live" : "Please change the page of {$group->name}", $input['ok'] ? 'Your page is live' : 'Please change your page', 'there', [$input['ok'] ? 'Share it with your members. When they share homes for your group, what they earn goes to the group.' : (string) $input['reason']], key: 'groups.page')));

        return redirect('/admin/groups')->with('message', 'Saved. The managers hear from us.');
    }

    /** Hides the page at once and stops its money, or lets it go on. */
    public function stop(Request $request, int $id): RedirectResponse
    {
        $group = Group::query()->findOrFail($id);
        $input = $request->validate(['stop' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $group->update(['status' => $input['stop'] ? 'stopped' : ($group->page === null ? 'draft' : 'live'), 'reason' => $input['stop'] ? $input['reason'] : null]);
        // A stopped account keeps its rewards on hold until someone at SRE has looked.
        $group->account()->update(['suspended_at' => $input['stop'] ? now() : null]);
        $this->audit->record($input['stop'] ? 'group.stopped' : 'group.started', "group:{$group->id}", reason: $input['reason']);

        return back()->with('message', $input['stop'] ? 'Stopped. Nobody sees the page now.' : 'The group can go on.');
    }
}
