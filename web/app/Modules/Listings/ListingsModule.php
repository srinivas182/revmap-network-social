<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;

final class ListingsModule extends Module
{
    public function key(): string
    {
        return 'listings';
    }

    public function name(): string
    {
        return 'Listings';
    }

    public function description(): string
    {
        return 'Homes, land, rural and commercial property, from draft to sold or let.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => [new MenuItem('All listings', '/admin/listings', 'listings', 16, StaffArea::Listings)],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) => [new MenuItem('My listings', '/listings', 'listings', 15, permission: Permission::Listings)],
            default => [],
        };
    }

    public function bindings(): array
    {
        return [OpenTimes::class => Times::class, ListingIntake::class => Listings::class, AgencyListings::class => AgencyHomes::class, PublicHomes::class => OpenHomes::class, HomesToPublish::class => Waiting::class];
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'people.role-changed' => [OnRoleChanged::class]];
    }

    public function today(): string
    {
        return ListingsToday::class;
    }

    public function overview(): string
    {
        return ListingsOverview::class;
    }
}
