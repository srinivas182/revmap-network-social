<?php

declare(strict_types=1);

namespace App\Modules\Search\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

final class HomesShape implements Shape
{
    public function of(array $page): array
    {
        return [
            'homes' => HomeCard::all($page['homes']), 'featured' => HomeCard::of($page['featured']), 'total' => $page['total'], 'countTo' => $page['countTo'], 'page' => $page['page'], 'perPage' => $page['perPage'], 'unpriced' => $page['unpriced'],
            'name' => $page['name'], 'places' => $page['places'], 'filters' => (object) $page['filters'], 'saved' => array_values($page['saved']), 'types' => $page['types'], 'features' => $page['features'],
        ];
    }
}
