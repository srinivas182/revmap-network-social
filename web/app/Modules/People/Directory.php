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

    public function names(array $ids): array
    {
        return Agency::query()->whereKey($ids)->pluck('name', 'id')->all();
    }

    public function approved(): array
    {
        return Agency::query()->whereHas('memberships', fn ($one) => $one->where('role', Role::Agency->value)->where('status', 'active'))->orderBy('name')->pluck('name', 'id')->all();
    }
}
