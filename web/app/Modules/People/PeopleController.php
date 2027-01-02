<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Platform\Audit\Audit;
use App\Platform\Audit\AuditEntry;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: find a person, see their roles and history, pause or help them. */
final class PeopleController
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));
        $role = Role::tryFrom((string) $request->string('role'));

        $isClosed = $request->boolean('closed');

        $people = User::query()->stillHere()->where('is_group', false)->when($isClosed, fn (Builder $query) => $query->whereNotNull('closes_at'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $inner) => $inner->whereLike('name', $like)->orWhereLike('email', $like)
                    ->orWhereIn('id', Membership::query()->select('user_id')->where('status', '<>', 'ended')->whereIn('agency_id', Agency::query()->select('id')->whereLike('name', $like))));
            })
            ->when($role !== null, fn (Builder $query) => $query->whereIn('id', Membership::query()->select('user_id')->where('role', $role?->value)->where('status', '<>', 'ended')))
            ->latest('id')->cursorPaginate(25)->withQueryString();

        $roles = Membership::query()->with('agency')->whereIn('user_id', array_column($people->items(), 'id'))->where('status', '<>', 'ended')->orderBy('id')->get()->groupBy('user_id');
        $counts = Membership::query()->toBase()->where('status', '<>', 'ended')->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return Inertia::render('people/index', [
            'closed' => $isClosed, 'closing' => User::query()->stillHere()->whereNotNull('closes_at')->count(), 'gone' => User::query()->where('email', 'like', 'closed-%@closed.invalid')->count(), 'search' => $search, 'chosenRole' => $role?->value, 'toApprove' => Membership::query()->where('status', 'waiting')->count(), 'waiting' => (object) Check::query()->where('status', 'waiting')->whereIn('membership_id', $roles->flatten()->pluck('id'))->get()->mapWithKeys(fn (Check $one): array => [(string) $roles->flatten()->firstWhere('id', $one->membership_id)?->user_id => $one->id])->all(),
            'people' => array_map(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'paused' => $user->suspended_at !== null, 'closes' => $user->closes_at?->toIso8601String(), 'joinedAt' => $user->created_at->toIso8601String(), 'seenAt' => $user->last_seen_at?->toIso8601String(),
                'roles' => array_values($roles->get($user->id, collect())->map(fn (Membership $one): string => $one->role->label())->all()),
                'agency' => $roles->get($user->id, collect())->map(fn (Membership $one): ?string => $one->agency?->name)->filter()->unique()->implode(', '),
            ], $people->items()),
            'older' => $people->nextPageUrl(), 'newer' => $people->previousPageUrl(),
            'noRole' => User::query()->stillHere()->where('is_group', false)->whereNotIn('id', Membership::query()->select('user_id')->where('status', '<>', 'ended'))->count(),
            'total' => User::query()->stillHere()->where('is_group', false)->count(), 'week' => User::query()->stillHere()->where('is_group', false)->where('created_at', '>=', now()->subDays(7))->count(), 'active' => User::query()->where('last_seen_at', '>=', now()->subDays(30))->count(), 'paused' => User::query()->whereNotNull('suspended_at')->count(),
            'byRole' => array_map(fn (Role $one): array => ['key' => $one->value, 'label' => $one->label(), 'value' => (int) ($counts[$one->value] ?? 0)], [...Role::open(), Role::Staff]),
        ]);
    }

    public function show(User $user): Response
    {
        return Inertia::render('people/show', ['person' => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone, 'paused' => $user->suspended_at !== null, 'closes' => $user->closes_at?->toIso8601String(), 'staff' => $user->is_staff,
            'joinedAt' => $user->created_at->toIso8601String(), 'seenAt' => $user->last_seen_at?->toIso8601String(),
            'introducedBy' => $user->introduced_by === null ? null : User::query()->whereKey($user->introduced_by)->value('name'),
            'introduced' => User::query()->where('introduced_by', $user->id)->count(), 'brought' => User::query()->where('introduced_by', $user->id)->latest('id')->limit(50)->get(['id', 'name', 'email', 'created_at'])->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name, 'email' => $one->email, 'joinedAt' => $one->created_at->toIso8601String()]),
            'roles' => Membership::query()->with('agency')->where('user_id', $user->id)->orderByRaw("status = 'ended'")->latest('id')->get()->map(fn (Membership $one): array => [
                'id' => $one->id, 'label' => $one->role->label(), 'agency' => $one->agency?->name, 'status' => $one->status, 'isOwner' => $one->role === Role::Agency, 'check' => $one->status === 'waiting' ? $one->checks()->where('status', 'waiting')->latest('id')->value('id') : null, 'licenceEnds' => $one->licence_expires_on?->toDateString(),
            ]),
            'history' => AuditEntry::query()->with('user:id,name')->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('subject', 'user:'.$user->id))->latest('id')->limit(20)->get()->map(fn (AuditEntry $entry): array => [
                'id' => $entry->id, 'at' => $entry->created_at->toIso8601String(), 'who' => $entry->user->name ?? 'System', 'action' => $entry->action, 'subject' => $entry->subject, 'reason' => $entry->reason,
            ]),
        ]]);
    }

    public function update(Request $request, #[CurrentUser] User $by, AccountGuard $guard, Audit $audit, User $user): RedirectResponse
    {
        $input = $request->validate(['do' => ['required', Rule::in(['pause', 'open', 'reset', 'sign-out'])], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        abort_if($user->id === $by->id, 403, 'Ask another person at SRE to do this for you.');
        abort_if($user->is_staff && $by->staff_areas !== null, 403, 'Only a full Admin can change another SRE person.');

        $ended = $guard->signedIn($user);

        match ($input['do']) {
            'pause' => $user->forceFill(['suspended_at' => now()])->save(),
            'open' => $user->forceFill(['suspended_at' => null])->save(),
            'reset' => $guard->resetSignIn($user),
            default => $guard->signOutEverywhere($user),
        };

        $audit->record("person.admin-{$input['do']}", 'user:'.$user->id, reason: $input['reason']);

        return back()->with('message', match ($input['do']) {
            'pause' => "{$user->firstName()} is signed out and cannot sign in.",
            'open' => "{$user->firstName()} can sign in again.",
            'reset' => "Sign-in is reset. {$user->firstName()} signs in with an email code and sets up again.",
            default => $ended === 0 ? "{$user->firstName()} was not signed in anywhere." : "{$user->firstName()} is signed out on {$ended} ".($ended === 1 ? 'device.' : 'devices.'),
        });
    }

    /** Pauses one role, or a whole agency when it is the owner's. Their listings stay as they are. */
    public function role(Request $request, People $people, int $id): RedirectResponse
    {
        $input = $request->validate(['do' => ['required', Rule::in(['pause', 'open'])], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $role = Membership::query()->whereKey($id)->firstOrFail();
        [$from, $to] = $input['do'] === 'pause' ? [['active', 'paused'], RoleContext::STOPPED] : [['paused', RoleContext::STOPPED], 'active'];
        abort_if(! in_array($role->status, $from, true), 409, 'Someone has already changed this role.');
        $all = $role->role === Role::Agency && $role->agency_id !== null ? Membership::query()->where('agency_id', $role->agency_id)->whereIn('status', $from)->get() : collect([$role]);
        $changed = 0;

        DB::transaction(function () use ($all, $role, $to, $input, $people, &$changed): void {
            foreach ($all as $one) {
                // Someone whose licence has ended stays paused until they send the new one.
                if ($to === 'active' && $one->id !== $role->id && $one->licence_expires_on?->isPast()) {
                    continue;
                }

                $people->setStatus($one, $to, $input['reason']);
                $changed++;
            }
        });

        return back()->with('message', ($to === 'active' ? 'Open again' : 'Paused').($changed > 1 ? " for {$changed} people." : ": {$role->role->label()}.").($to === 'active' ? '' : ' It stops at their next press.'));
    }
}
