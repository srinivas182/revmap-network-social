<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\People\Contracts\Arrivals;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Adds, reads and ends roles. */
final class People implements Arrivals, Memberships, RoleSource
{
    public function __construct(private readonly EventRecorder $events, private readonly Audit $audit, private readonly RoleRules $rules) {}

    public function with(?Role $role): Builder
    {
        return User::query()->where('is_group', false)->whereNull('closes_at')->whereIn('id', Membership::query()->where('status', 'active')->where('role', '!=', Role::Admin->value)->when($role !== null, fn (Builder $query) => $query->where('role', $role?->value))->select('user_id'));
    }

    public function join(User $user, Role $role): void
    {
        DB::transaction(function () use ($user, $role): void {
            // Everyone can look for a home, so every account starts as a member. Only a group stands alone, and who joins for Stays sees only stays.
            $isAlone = in_array($role, [Role::Guest, Role::Host], true) || ($role === Role::Community && $this->rules->communityIsAlone());
            $chosen = $isAlone ? $this->add($user, $role) : $this->add($user, Role::Buyer);
            $chosen = $role === $chosen->role ? $chosen : $this->add($user, $role);
            $user->forceFill(['last_role' => (string) $chosen->id])->save();
        });
    }

    public function arrive(User $user, Role $role, ?int $agencyId = null, ?array $business = null): ?int
    {
        return DB::transaction(function () use ($user, $role, $agencyId, $business): ?int {
            $member = $this->add($user, Role::Buyer);
            $agency = $agencyId === null ? null : Agency::query()->find($agencyId);

            if ($business !== null && $role === Role::Agency) {
                $agency = Agency::query()->firstOrCreate(['owner_id' => $user->id], $business);
            }

            // SRE never takes over an approval. Whoever needs a licence sends it here, as everyone does.
            $chosen = $role === Role::Buyer ? $member : $this->add($user, $role, in_array($role, [Role::Agency, Role::Agent, Role::Staff, Role::PropertyManager], true) ? $agency : null);
            $user->last_role ?? $user->forceFill(['last_role' => (string) $chosen->id])->save();

            return $role === Role::Agency ? $agency?->id : null;
        });
    }

    /** @param list<string>|null $permissions */
    public function add(User $user, Role $role, ?Agency $agency = null, ?string $status = null, ?array $permissions = null, ?int $office = null, string $pays = 'agency'): Membership
    {
        return DB::transaction(function () use ($user, $role, $agency, $status, $permissions, $office, $pays): Membership {
            $existing = Membership::query()->where(['user_id' => $user->id, 'role' => $role->value, 'agency_id' => $agency?->id])->where('status', '<>', 'ended')->first();

            if ($existing !== null) {
                return $existing;
            }

            $membership = Membership::query()->create([
                'user_id' => $user->id, 'role' => $role, 'agency_id' => $agency?->id, 'permissions' => $permissions, 'office_id' => $office, 'pays' => $pays,
                'status' => $status ?? ($role->needsApproval() ? 'todo' : 'active'),
                'approved_at' => $role->needsApproval() ? null : now(),
            ]);
            $this->audit->record('role.added', 'user:'.$user->id, after: ['role' => $role->value]);

            return $membership;
        });
    }

    /**
     * Someone comes to work for an agency. The role they have on their own goes with them, so there is one record.
     * Only an agent who still sells homes alone keeps both, until those homes are done.
     *
     * @param  list<string>|null  $permissions
     */
    public function bring(User $user, Role $role, Agency $agency, ?array $permissions = null, ?int $office = null, string $pays = 'agency'): Membership
    {
        return DB::transaction(function () use ($user, $role, $agency, $permissions, $office, $pays): Membership {
            $there = Membership::query()->where(['user_id' => $user->id, 'role' => $role->value, 'agency_id' => $agency->id])->where('status', '<>', 'ended')->first();
            $own = Membership::query()->where(['user_id' => $user->id, 'role' => $role->value])->whereNull('agency_id')->where('status', '<>', 'ended')->first();

            if ($there !== null || $own === null || $own->status === 'paused') {
                return $there ?? $this->add($user, $role, $agency, $role === Role::Staff ? 'active' : 'todo', $permissions, $office, $pays);
            }

            if ($own->status === 'active' && app(OpenTimes::class)->sales($user, $own->context()) !== []) {
                $new = $this->add($user, $role, $agency, 'active', $permissions, $office, $pays);
                $new->update(['approved_at' => now(), 'licence_expires_on' => $own->licence_expires_on]);

                return $new;
            }

            $own->update(['agency_id' => $agency->id, 'permissions' => $permissions, 'office_id' => $office, 'pays' => $pays]);
            $this->audit->record('role.moved', 'user:'.$user->id, after: ['role' => $role->value, 'agency' => $agency->id]);

            return $own;
        });
    }

    public function setStatus(Membership $membership, string $status, ?string $reason = null): void
    {
        $before = $membership->status;

        if ($before === $status) {
            return;
        }

        DB::transaction(function () use ($membership, $status, $before, $reason): void {
            $membership->update(['status' => $status, 'approved_at' => $status === 'active' ? ($membership->approved_at ?? now()) : $membership->approved_at]);
            $this->audit->record('role.changed', 'user:'.$membership->user_id, ['status' => $before], ['role' => $membership->role->value, 'status' => $status], $reason);
            $this->events->record(new RoleChanged($membership->user_id, $membership->id, $membership->role->value, $membership->agency_id, $status, $status === 'ended' ? $membership->heir_id : null));
        });
    }

    public function working(int $userId, array $roles): array
    {
        return array_values(Membership::query()->where(['user_id' => $userId, 'status' => 'active'])->whereIn('role', array_map(fn (Role $role): string => $role->value, $roles))->get()->map(fn (Membership $one): int => $one->agency_id ?? 0)->all());
    }

    public function paysOwn(int $userId, int $agencyId): bool
    {
        return Membership::query()->where(['user_id' => $userId, 'agency_id' => $agencyId, 'status' => 'active', 'pays' => 'own'])->exists();
    }

    public function owns(User $user): ?string
    {
        return Agency::query()->where('owner_id', $user->id)->whereHas('memberships', fn (Builder $query) => $query->where('status', '<>', 'ended'))->value('name');
    }

    public function group(User $user): ?array
    {
        $check = Check::query()->where('status', 'approved')->whereNotNull('business_name')->whereNotNull('abn')->whereHas('membership', fn (Builder $one) => $one->where(['user_id' => $user->id, 'role' => Role::Community->value, 'status' => 'active']))->latest('id')->first();

        return $check === null ? null : ['name' => (string) $check->business_name, 'abn' => (string) $check->abn];
    }

    public function endAll(User $user): void
    {
        foreach (Membership::query()->with(['user', 'agency'])->where('user_id', $user->id)->where('status', '<>', 'ended')->get() as $one) {
            $one->agency_id === null ? $this->setStatus($one, 'ended', 'They closed their account') : app(Team::class)->resign($one, null);
        }
    }

    public function needsTwoSteps(User $user): bool
    {
        $roles = array_column(array_filter(Role::cases(), fn (Role $role): bool => $role->needsTwoSteps()), 'value');

        return Membership::query()->where('user_id', $user->id)->where('status', '<>', 'ended')->whereIn('role', $roles)->exists();
    }

    public function all(User $user): array
    {
        $contexts = Membership::query()->with('agency')->where('user_id', $user->id)->where('status', '<>', 'ended')
            ->orderBy('id')->get()->map(fn (Membership $membership): RoleContext => $membership->context())->all();

        return $user->is_staff
            ? [new RoleContext('admin', Role::Admin, true, permissions: $user->staff_areas), ...array_values($contexts)]
            : array_values($contexts);
    }
}
