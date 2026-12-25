<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Api;

use App\Platform\Api\Shape;

final class FollowShape implements Shape
{
    public function of(array $page): array
    {
        $agent = $page['agent'];

        return [...array_intersect_key($page, array_flip(['numbers', 'days', 'visits', 'zone', 'note', 'reads', 'wantsReport', 'card', 'reports', 'advice', 'offers'])), 'home' => [...$page['home'], 'photo' => $page['home']['photo'] === null ? null : url($page['home']['photo'])], 'agent' => $agent === null ? null : [...$agent, 'photo' => $agent['photo'] === null ? null : url($agent['photo'])]];
    }
}
