<?php

declare(strict_types=1);

namespace App\Modules\Ideas\Api;

use App\Platform\Api\Shape;

final class IdeasShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page, array_flip(['ideas', 'thanks', 'steps', 'gift', 'wall']));
    }
}
