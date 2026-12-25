<?php

declare(strict_types=1);

namespace App\Modules\Groups\Api;

use App\Platform\Api\Shape;

/** Empty lists when the person manages no group yet. */
final class GroupShape implements Shape
{
    public function of(array $page): array
    {
        $group = $page['group'] ?? null;

        return ['group' => $group === null ? null : array_intersect_key($group, array_flip(['id', 'name', 'status', 'slug'])), ...array_intersect_key([...['groups' => [], 'raised' => 0, 'available' => 0, 'pending' => 0, 'leaving' => 0, 'steps' => [], 'links' => 0, 'supporters' => [], 'asks' => [], 'payout' => null, 'rows' => []], ...$page], array_flip(['groups', 'raised', 'available', 'pending', 'leaving', 'steps', 'links', 'supporters', 'asks', 'payout', 'rows']))];
    }
}
