<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Api;

use App\Platform\Api\Shape;

final class CallShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page['call'], array_flip(['token', 'name', 'with', 'about', 'phone', 'start', 'end', 'zone', 'isOff', 'isOver', 'reason']));
    }
}
