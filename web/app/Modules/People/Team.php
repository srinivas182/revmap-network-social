<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** An agency's people. Every method is given the agency, so one can never touch another's. */
final class Team
{
    public function __construct(
        private readonly People $people,
        private readonly Messenger $messenger, private readonly Notifier $notifier,
        private readonly Audit $audit,
        private readonly AgencyDirectory $directory,
    ) {}

    /** @param list<string> $permissions */
    public function invite(int $agencyId, User $by, string $email, Role $role, array $permissions, ?int $office = null, string $pays = 'agency'): void
    {
        $agency = Agency::query()->findOrFail($agencyId);
        $token = Str::random(48);

        DB::transaction(function () use ($agencyId, $by, $email, $role, $permissions, $token, $office, $pays): void {
            Invitation::query()->where(['agency_id' => $agencyId, 'email' => $email])->whereNull('accepted_at')->update(['ended_at' => now()]);
            Invitation::query()->create([
                'agency_id' => $agencyId, 'email' => $email, 'role' => $role, 'permissions' => $permissions, 'office_id' => $office, 'pays' => $role === Role::Staff ? 'agency' : $pays,
                'token_hash' => hash('sha256', $token), 'invited_by' => $by->id, 'expires_at' => now()->addDays(7),
            ]);
            $this->audit->record('team.invited', 'agency:'.$agencyId, after: ['role' => $role->value, 'permissions' => $permissions]);
        });

        $this->messenger->email($email, new Letter(
            "{$by->name} invited you to {$agency->name}", "Join {$agency->name}", 'there',
            ["{$by->name} would like you to join {$agency->name} on Social Real Estate as {$role->label()}. It takes about a minute."],
            button: 'Join the team', link: url("/invite/{$token}"), note: 'This link works for 7 days, only for this email.',
            key: 'people.invite',
        ));
    }

    public function accept(Invitation $invitation, User $user): Membership
    {
        return DB::transaction(function () use ($invitation, $user): Membership {
            $open = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($open->isOpen(), 410);
            $other = in_array($open->role, RoleRules::AGENTS, true) ? app(RoleRules::class)->agencyOf($user->id, $open->agency_id) : null;

            if ($other !== null) {
                throw ValidationException::withMessages(['agency' => "You work for {$other}. An agent works for one agency. Leave it first, under My roles."]);
            }

            $open->update(['accepted_at' => now()]);

            // The agency vouches for office staff. An agent still shows a licence.
            $membership = $this->people->bring($user, $open->role, $invitation->agency ?? abort(410), $open->permissions, $open->office_id, $open->pays);
            $user->forceFill(['last_role' => (string) $membership->id])->save();
            $this->audit->record('team.joined', 'agency:'.$open->agency_id, after: ['role' => $open->role->value]);

            return $membership;
        });
    }

    /** @param list<string> $permissions */
    public function allow(int $agencyId, int $membershipId, array $permissions, ?int $office, string $pays): void
    {
        $membership = $this->find($agencyId, $membershipId);
        $before = $membership->only(['permissions', 'office_id', 'pays']);
        $membership->update(['permissions' => $permissions, 'office_id' => $office, 'pays' => $membership->role === Role::Staff ? 'agency' : $pays]);
        $this->audit->record('team.permissions', 'user:'.$membership->user_id, $before, $membership->only(['permissions', 'office_id', 'pays']));
    }

    /** Now, or after a last day. Until then they work as usual, and everyone can see who takes over. */
    public function remove(int $agencyId, int $membershipId, string $reason, ?int $heir = null, ?CarbonImmutable $lastDay = null): void
    {
        $this->leave($this->find($agencyId, $membershipId), $reason, $heir, $lastDay);
    }

    /** Someone leaves by themselves. */
    public function resign(Membership $membership, ?CarbonImmutable $lastDay): void
    {
        $agency = (int) $membership->agency_id;
        $this->leave($membership, 'They left by themselves', null, $lastDay);
        $owner = User::query()->whereKey($this->directory->owner($agency))->first();
        $name = $membership->user->name;

        if ($owner !== null) {
            $letter = $lastDay === null
                ? new Letter("{$name} left your agency", "{$name} left", Str::before($owner->name, ' '), ["{$name} no longer has access.", 'Their homes and open leads are yours now. You can give them to someone else.'], button: 'See your team', link: url('/team'), key: 'people.left')
                : new Letter("{$name} leaves on {$lastDay->format('j F')}", "{$name} leaves on {$lastDay->format('j F')}", Str::before($owner->name, ' '), ['Until then they work as usual.', 'Choose who takes over their homes and open leads. If you choose nobody, you get them.'], button: 'Choose who takes over', link: url('/team'), key: 'people.leaves');
            $this->notifier->tell($owner, new Alert(AlertKind::Team, "team.{$membership->id}.left.{$lastDay?->toDateString()}", $letter->subject, $letter->lines[0], '/team', $letter));
        }
    }

    public function stay(int $agencyId, int $membershipId): void
    {
        $membership = $this->find($agencyId, $membershipId);
        $membership->update(['leaves_on' => null, 'heir_id' => null]);
        $this->audit->record('team.stays', 'user:'.$membership->user_id);
    }

    public function leave(Membership $membership, string $reason, ?int $heir, ?CarbonImmutable $lastDay): void
    {
        DB::transaction(function () use ($membership, $reason, $heir, $lastDay): void {
            $membership->update(['heir_id' => $heir, 'leaves_on' => $lastDay]);

            if ($lastDay !== null) {
                $this->audit->record('team.leaves-later', 'user:'.$membership->user_id, after: ['last_day' => $lastDay->toDateString(), 'heir' => $heir], reason: $reason);

                return;
            }

            $this->people->setStatus($membership, 'ended', $reason);
            // Invitations they sent stop too, so they cannot let themselves back in.
            Invitation::query()->where(['agency_id' => $membership->agency_id, 'invited_by' => $membership->user_id])->whereNull('accepted_at')->whereNull('ended_at')->update(['ended_at' => now()]);
        });

        $new = $lastDay !== null || $heir === null ? null : User::query()->whereKey($heir)->first();

        if ($new !== null) {
            $title = "You take over from {$membership->user->name}";
            $words = "The homes and open leads of {$membership->user->name} are yours now.";
            $this->notifier->tell($new, new Alert(AlertKind::Team, "team.{$membership->id}.heir", $title, $words, '/listings', new Letter($title, $title, $new->firstName(), [$words], button: 'See your homes', link: url('/listings'), key: 'people.heir')));
        }
    }

    /** @param array{name: string, address: string|null} $fields */
    public function office(int $agencyId, ?int $id, array $fields): void
    {
        $office = $id === null ? new Office(['agency_id' => $agencyId]) : Office::query()->where('agency_id', $agencyId)->findOrFail($id);
        $office->fill($fields)->save();
        $this->audit->record('team.office', 'agency:'.$agencyId, after: $fields);
    }

    /** Its people stay in the agency, without an office. */
    public function closeOffice(int $agencyId, int $id): void
    {
        $office = Office::query()->where('agency_id', $agencyId)->findOrFail($id);
        $office->delete();
        $this->audit->record('team.office-closed', 'agency:'.$agencyId, ['name' => $office->name]);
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
