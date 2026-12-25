<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Api;

use App\Platform\Api\Shape;

final class SellShape implements Shape
{
    public function of(array $page): array
    {
        $photo = fn (array $one): array => [...$one, 'photo' => $one['photo'] === null ? null : url($one['photo'])];

        return ['cards' => array_values(array_map($photo, is_array($page['cards']) ? $page['cards'] : $page['cards']->all())), 'homes' => array_map($photo, $page['homes'])];
    }
}
