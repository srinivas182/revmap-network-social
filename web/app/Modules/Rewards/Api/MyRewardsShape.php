<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Api;

use App\Platform\Api\Shape;

final class MyRewardsShape implements Shape
{
    public function of(array $page): array
    {
        return ['sums' => $page['sums'], 'rewards' => $page['rewards'], 'how' => $page['how']];
    }
}
