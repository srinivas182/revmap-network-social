<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;

final class EarnShape implements Shape
{
    public function of(array $page): array
    {
        return [...array_intersect_key($page, array_flip(['steps', 'shared', 'days', 'money', 'joined', 'link', 'groups', 'earns', 'ad'])), 'homes' => HomeCard::all($page['homes']), 'today' => array_map(fn (array $one): array => ['kind' => $one['kind'], 'tag' => $one['tag'], 'words' => $one['words'], 'home' => HomeCard::all([$one['home']])[0]], $page['today'])];
    }
}
