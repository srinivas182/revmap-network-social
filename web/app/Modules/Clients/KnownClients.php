<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Platform\Known\Known;
use App\Platform\Known\ProvidesKnown;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

final class KnownClients implements ProvidesKnown
{
    public function known(User $user, RoleContext $role): array
    {
        return $role->role !== Role::BuyersAgent ? [] : array_values(Brief::query()->where('agent_id', $user->id)->orderByDesc('id')->limit(300)->get()->map(fn (Brief $one): Known => new Known($one->name, $one->email, $one->phone, 'buyer', 'Your clients'))->all());
    }
}
