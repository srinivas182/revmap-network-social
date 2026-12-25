<?php

declare(strict_types=1);

namespace App\Modules\Offers\Api;

use App\Platform\Api\Shape;

final class ListShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page, array_flip(['rounds', 'mine']));
    }
}
