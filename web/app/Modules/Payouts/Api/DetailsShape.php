<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Api;

use App\Platform\Api\Shape;

final class DetailsShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page, array_flip(['kinds', 'states', 'percent', 'over', 'days', 'now', 'me']));
    }
}
