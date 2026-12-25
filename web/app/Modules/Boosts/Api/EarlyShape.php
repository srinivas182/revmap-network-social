<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

/** No prices of a membership here: the app sells nothing. */
final class EarlyShape implements Shape
{
    public function of(array $page): array
    {
        return [...array_intersect_key($page, array_flip(['isMember', 'ends', 'total', 'suburbs', 'days', 'fits', 'wants'])), 'homes' => array_map(fn (array $one): array => [...(HomeCard::of($one) ?? []), 'opens' => $one['opens']], $page['homes'])];
    }
}
