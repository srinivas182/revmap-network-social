<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Api;

use App\Platform\Api\Shape;

final class NewsShape implements Shape
{
    public function of(array $page): array
    {
        return ['messages' => TalksShape::messages($page['messages']), 'hasOlder' => $page['hasOlder'], ...array_intersect_key($page, ['seenTo' => 1, 'isClosed' => 1, 'isBlocked' => 1])];
    }
}
