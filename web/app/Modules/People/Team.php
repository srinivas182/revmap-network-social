<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** An agency's people. Every method is given the agency, so one can never touch another's. */
final class Team
{
    public function __construct(
        private readonly People $people,
        private readonly Messenger $messenger,
        private readonly Audit $audit,
    ) {}

    /** @param list<string> $permissions */
    public function invite(int $agencyId, User $by, string $email, Role $role, array $permissions): void
    {
        $agency = Agency::query()->findOrFail($agencyId);
        $token = Str::random(48);

        DB::transaction(function () use ($agencyId, $by, $email, $role, $permissions, $token): void {
            Invitation::query()->where(['agency_id' => $agencyId, 'email' => $email])->whereNull('accepted_at')->update(['ended_at' => now()]);
            Invitation::query()->create([
                'agency_id' => $agencyId, 'email' => $email, 'role' => $role, 'permissions' => $permissions,
                'token_hash' => hash('sha256', $token), 'invited_by' => $by->id, 'expires_at' => now()->addDays(7),
            ]);
            $this->audit->record('team.invited', 'agency:'.$agencyId, after: ['role' => $role->value, 'permissions' => $permissions]);
        });

        $this->messenger->email($email, new Letter(
            "{$by->name} invited you to {$agency->name}", "Join {$agency->name}", 'there',
            ["{$by->name} would like you to join {$agency->name} on Social Real Estate as {$role->label()}. It takes about a minute."],
            button: 'Join the team', link: url("/invite/{$token}"), note: 'This link works for 7 days, only for this email.',
        ));
    }

    public function accept(Invitation $invitation, User $user): Membership
    {
        return DB::transaction(function () use ($invitation, $user): Membership {
            $open = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($open->isOpen(), 410);
            $open->update(['accepted_at' => now()]);

            // The agency vouches for office staff. An agent still shows a licence.
            $membership = $this->people->add($user, $open->role, $invitation->agency, $open->role === Role::Staff ? 'active' : 'todo', $open->permissions);
            $user->forceFill(['last_role' => (string) $membership->id])->save();
            $this->audit->record('team.joined', 'agency:'.$open->agency_id, after: ['role' => $open->role->value]);

            return $membership;
        });
    }

    /** @param list<string> $permissions */
    public function allow(int $agencyId, int $membershipId, array $permissions): void
    {
        $membership = $this->find($agencyId, $membershipId);
        $before = $membership->permissions;
        $membership->update(['permissions' => $permissions]);
        $this->audit->record('team.permissions', 'user:'.$membership->user_id, ['permissions' => $before], ['permissions' => $permissions]);
    }

    public function remove(int $agencyId, int $membershipId, string $reason): void
    {
        $this->people->setStatus($this->find($agencyId, $membershipId), 'ended', $reason);
    }

    public function endInvitation(int $agencyId, int $id): void
    {
        Invitation::query()->where('agency_id', $agencyId)->findOrFail($id)->update(['ended_at' => now()]);
        $this->audit->record('team.invitation-ended', 'agency:'.$agencyId);
    }

    private function find(int $agencyId, int $membershipId): Membership
    {
        return Membership::query()->where('agency_id', $agencyId)->where('role', '<>', Role::Agency->value)->where('status', '<>', 'ended')->findOrFail($membershipId);
    }
}
