<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Access\Contracts\AccountGuard;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;
use App\Platform\Overview\Today;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of every role. Later sprints add each role's own numbers through their modules. */
final class HomeController
{
    public function __invoke(#[CurrentUser] User $user, CurrentRole $current, AccountGuard $guard, Messenger $messenger, Today $today, Wardrobe $wardrobe, Features $features): Response|RedirectResponse
    {
        $role = $current->get();

        if ($role === null || $role->role === Role::Admin || $role->isStopped()) {
            return redirect($role?->role === Role::Admin ? '/admin' : '/roles');
        }

        // Who came for a holiday starts with stays.
        if ($role->role === Role::Guest || $role->role === Role::Host) {
            // HQ can close stays. Their account and everything in it stays, so they can still come in.
            if (! $features->enabled('module.stays', $user)) {
                return redirect('/profile')->with('message', 'Stays are closed for now. Everything of yours is kept.');
            }

            return redirect($role->role === Role::Guest ? '/trips' : '/host');
        }

        $weeks = DB::table('users')->where('introduced_by', $user->id)->where('created_at', '>=', now()->subWeeks(7)->startOfWeek())
            ->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        ['kpis' => $kpis, 'tasks' => $tasks] = $today->of($user, $role);

        return Inertia::render('people/home', [
            'panels' => $today->panels($user, $role), 'kpis' => $kpis, 'tasks' => array_slice($tasks, 0, 12), 'works' => in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::Advertiser], true),
            'more' => $features->enabled('people.more-roles', $user) ? $wardrobe->next($user, $role->role) : [],
            'firstName' => $user->firstName(),
            'purpose' => $role->role->purpose(),
            'steps' => $this->steps($user, $role, $guard, $messenger),
            'shareLink' => $user->share_code === null ? null : route('introducer', $user->share_code),
            'introduced' => DB::table('users')->where('introduced_by', $user->id)->count(),
            'introducedByWeek' => array_map(function (int $ago) use ($weeks): array {
                $week = now()->subWeeks($ago)->startOfWeek()->toDateString();

                return ['at' => $week, 'total' => (int) ($weeks[$week] ?? 0)];
            }, range(7, 0)),
            'team' => $role->agencyId === null ? null : Membership::query()->where('agency_id', $role->agencyId)->where('status', 'active')->count(),
            'licenceEnds' => Membership::query()->find((int) $role->id)?->licence_expires_on?->toDateString(),
        ]);
    }

    /** @return list<array{title: string, detail: string, href: string, done: bool, waiting: bool}> */
    private function steps(User $user, RoleContext $role, AccountGuard $guard, Messenger $messenger): array
    {
        $steps = [$this->step('Protect your account', 'Use your face, fingerprint or a password.', '/account/security', $guard->hasStrongSignIn($user))];

        if ($messenger->canText()) {
            $steps[] = $this->step('Add your mobile', 'Get codes and visit reminders by text.', '/account/security', $user->phone_verified_at !== null);
        }

        if ($role->role->needsAbn()) {
            $detail = match ($role->status) {
                'waiting' => 'We are checking your details. We will email you.',
                'more' => 'We need one more thing from you.',
                'refused' => 'We could not approve this. See why and send it again.',
                'paused' => 'Your licence has ended. Send the new one.',
                default => 'Your ABN'.($role->role->needsLicence() ? ' and licence' : '').'. It takes about two minutes.',
            };
            $steps[] = $this->step('Get approved', $detail, "/checks/{$role->id}", $role->approved, $role->status === 'waiting');
        }

        if ($role->role === Role::Agency) {
            $steps[] = $this->step('Invite your team', $role->approved ? 'Add your agents and office staff.' : 'Opens when you are approved.', $role->approved ? '/team' : "/checks/{$role->id}", Membership::query()->where('agency_id', $role->agencyId)->whereNotNull('agency_id')->where('status', '<>', 'ended')->count() > 1, ! $role->approved);
        }

        return $steps;
    }

    /** @return array{title: string, detail: string, href: string, done: bool, waiting: bool} */
    private function step(string $title, string $detail, string $href, bool $done, bool $waiting = false): array
    {
        return ['title' => $title, 'detail' => $detail, 'href' => $href, 'done' => $done, 'waiting' => $waiting];
    }
}
