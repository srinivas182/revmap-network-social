<?php

declare(strict_types=1);

namespace App\Modules\Search\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

final class CardsShape implements Shape
{
    public function of(array $page): array
    {
        return ['homes' => HomeCard::all(array_values($page))];
    }
}
