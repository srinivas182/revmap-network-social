<?php

declare(strict_types=1);

namespace App\Platform\Modules;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Roles\RoleContext;

/** The pages of the back office that one person may open, in the role they use now. */
final readonly class Menu
{
    public function __construct(private ModuleRegistry $modules, private Features $features) {}

    /** @return list<MenuItem> */
    public function of(User $user, ?RoleContext $role): array
    {
        $items = [];

        if ($role === null) {
            return [];
        }

        foreach ($this->modules->all() as $module) {
            if ($module->isCore() || $this->features->enabled($module->switchKey(), $user)) {
                foreach ($module->menuFor($role) as $item) {
                    if (($item->area === null || $role->can($item->area)) && ($item->permission === null || $role->can($item->permission))) {
                        $items[] = $item;
                    }
                }
            }
        }

        $only = $role->role->onlyPages();
        $items = $only === null ? $items : array_values(array_filter($items, fn (MenuItem $one): bool => in_array(explode('/', ltrim((string) parse_url($one->href, PHP_URL_PATH), '/'))[0], $only, true)));
        usort($items, fn (MenuItem $a, MenuItem $b): int => $a->order <=> $b->order);

        return $items;
    }
}
