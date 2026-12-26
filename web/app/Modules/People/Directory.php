<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\Role;
use Illuminate\Support\Str;

final class Directory implements AgencyDirectory
{
    public function agentByEmail(int $agencyId, string $email): ?int
    {
        return Membership::query()->where('agency_id', $agencyId)->where('status', 'active')
            ->whereHas('user', fn ($user) => $user->where('email', Str::lower(trim($email))))->orderBy('id')->value('user_id');
    }

    public function team(int $agencyId): array
    {
        return Membership::query()->with('user:id,name')->where(['agency_id' => $agencyId, 'status' => 'active'])->whereIn('role', [Role::Agent->value, Role::Agency->value, Role::PropertyManager->value])
            ->get()->mapWithKeys(fn (Membership $one): array => [$one->user_id => $one->user->name])->sort()->all();
    }

    public function everyone(int $agencyId): array
    {
        return Membership::query()->with('user:id,name')->where(['agency_id' => $agencyId, 'status' => 'active'])->get()->mapWithKeys(fn (Membership $one): array => [$one->user_id => $one->user->name])->sort()->all();
    }

    public function of(int $userId): array
    {
        return array_values(Membership::query()->where(['user_id' => $userId, 'status' => 'active'])->whereNotNull('agency_id')->distinct()->pluck('agency_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function business(int $agencyId): ?array
    {
        $agency = Agency::query()->find($agencyId);

        return $agency === null ? null : ['name' => $agency->name, 'abn' => $agency->abn];
    }

    public function owner(int $agencyId): ?int
    {
        return Membership::query()->where(['agency_id' => $agencyId, 'status' => 'active', 'role' => Role::Agency->value])->orderBy('id')->value('user_id');
    }

    public function roster(int $agencyId): array
    {
        $found = [];

        // Someone who left and came back counts as here.
        foreach (Membership::query()->with('user:id,name')->where('agency_id', $agencyId)->whereIn('role', [Role::Agent->value, Role::Agency->value, Role::PropertyManager->value])->orderByRaw("status = 'ended' desc")->orderBy('id')->get() as $one) {
            $found[$one->user_id] = ['name' => $one->user->name, 'office' => $one->office_id, 'here' => $one->status !== 'ended'];
        }

        return $found;
    }

    public function offices(int $agencyId): array
    {
        return Office::query()->where('agency_id', $agencyId)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function names(array $ids): array
    {
        return Agency::query()->whereKey($ids)->pluck('name', 'id')->all();
    }

    public function approved(): array
    {
        return Agency::query()->whereHas('memberships', fn ($one) => $one->where('role', Role::Agency->value)->where('status', 'active'))->orderBy('name')->pluck('name', 'id')->all();
    }
}
