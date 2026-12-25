<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\RentHomes;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;

final readonly class RentalsHelp implements ProvidesHelp
{
    public function __construct(private RentHomes $homes, private Gate $gate) {}

    public function signs(User $user, RoleContext $role): array
    {
        if (! in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) || ! $role->can(Permission::Listings) || ! $this->gate->isOpen($user)) {
            return [];
        }

        $homes = $this->homes->of($user, $role);
        $old = Application::query()->whereIn('listing_id', array_keys($homes))->where('status', 'sent')->where('created_at', '<', now()->subDays(2))->orderBy('id')->get(['id', 'listing_id', 'created_at']);

        return $old->isEmpty() ? [] : [new Sign('rent.late', $old->count() === 1 ? 'Nobody opened an application yet' : "Nobody opened {$old->count()} applications yet", 'These people look for a home. Tell them where they stand.', [['Older than 2 days', (string) $old->count()], ['Oldest', ($homes[$old->firstOrFail()->listing_id]['address'] ?? '').', '.$old->firstOrFail()->created_at->setTimezone('Australia/Melbourne')->format('j M')]], '/applications', 'Read them', 'warn', 2)];
    }

    public function topics(User $user, RoleContext $role): array
    {
        return [];
    }
}
