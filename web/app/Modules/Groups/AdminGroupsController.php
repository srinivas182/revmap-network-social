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
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: look at a page before the public sees it, and stop a group when something is wrong. */
final class AdminGroupsController
{
    public function __construct(private readonly Ledger $ledger, private readonly FileStore $files, private readonly Audit $audit, private readonly Notifier $notifier) {}

    public function index(): Response
    {
        $all = Group::query()->withCount(['people as managers' => fn (Builder $one) => $one->where(['role' => 'manager', 'status' => 'active']), 'people as supporters' => fn (Builder $one) => $one->where(['role' => 'supporter', 'status' => 'active'])])->orderByRaw('sent_at is null')->orderBy('sent_at')->orderByDesc('id')->limit(200)->get();
        $rows = $all->map(fn (Group $one): array => ['id' => $one->id, 'name' => $one->name, 'status' => $one->status, 'waits' => $one->sent_at !== null, 'managers' => (int) $one->getAttribute('managers'), 'supporters' => (int) $one->getAttribute('supporters'), 'raised' => $this->ledger->earned($one->account_id)]);

        return Inertia::render('groups/admin', ['groups' => $rows, 'numbers' => ['live' => $all->where('status', 'live')->count(), 'waits' => $all->whereNotNull('sent_at')->count(), 'supporters' => (int) $rows->sum('supporters'), 'raised' => (int) $rows->sum('raised')]]);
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

        if ($input['ok'] && $draft !== null) {
            $group->update(['page' => Arr::except($draft, 'name'), 'name' => $draft['name'], 'draft' => null, 'sent_at' => null, 'reason' => null, 'status' => $group->status === 'draft' ? 'live' : $group->status, 'live_at' => $group->live_at ?? now()]);
            $group->account->update(['name' => $draft['name']]);
        } else {
            $group->update(['sent_at' => null, 'reason' => $input['reason']]);
        }

        $this->audit->record($input['ok'] ? 'group.page-ok' : 'group.page-refused', "group:{$group->id}", reason: $input['reason'] ?? null);
        $this->notifier->tell($group->account, new Alert(AlertKind::Group, 'page.'.now()->getTimestamp(), $input['ok'] ? 'Your page is live' : 'Please change your page', $input['ok'] ? 'Share it with your members, so they can help.' : $input['reason'], '/group', new Letter($input['ok'] ? "The page of {$group->name} is live" : "Please change the page of {$group->name}", $input['ok'] ? 'Your page is live' : 'Please change your page', 'there', [$input['ok'] ? 'Share it with your members. When they share homes for your group, what they earn goes to the group.' : (string) $input['reason']])));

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
