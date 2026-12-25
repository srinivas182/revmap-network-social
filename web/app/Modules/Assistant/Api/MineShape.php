<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Api;

use App\Platform\Api\Shape;

final class MineShape implements Shape
{
    public function of(array $page): array
    {
        return [...array_intersect_key($page, array_flip(['numbers', 'coming', 'others', 'places', 'gaps'])), 'path' => $page['link']['path'], 'title' => $page['link']['title']];
    }
}
