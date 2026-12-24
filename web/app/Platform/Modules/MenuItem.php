<?php

declare(strict_types=1);

namespace App\Platform\Modules;

use App\Platform\Roles\Permission;
use App\Platform\Roles\StaffArea;

/** One line in a role's menu. Admin lines may belong to one part of Admin. */
final readonly class MenuItem
{
    public function __construct(
        public string $label,
        public string $href,
        public string $icon,
        public int $order = 100,
        public ?StaffArea $area = null,
        public ?Permission $permission = null,
    ) {}
}
