<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;

final class NetworkModule extends Module
{
    public function key(): string
    {
        return 'network';
    }

    public function name(): string
    {
        return 'My network';
    }

    public function description(): string
    {
        return 'Shows each member who joined after their link, and the people those people brought. A member can write to the people they brought themselves.';
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Network tree', '/admin/network', 'tree', 14, StaffArea::People)] : [new MenuItem('Who joined', '/network', 'joined', 14), new MenuItem('Network tree', '/network/tree', 'tree', 14)];
    }

    public function samples(): string
    {
        return NetworkSamples::class;
    }

    public function moments(): string
    {
        return NetworkMoments::class;
    }
}
