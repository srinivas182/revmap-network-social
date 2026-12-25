<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Api;

use App\Platform\Api\Shape;

final class AnswerShape implements Shape
{
    public function of(array $page): array
    {
        return [...array_intersect_key($page, array_flip(['id', 'state', 'text', 'ai', 'sources', 'points', 'items', 'steps', 'search', 'note', 'call', 'invite'])), 'homes' => array_map(fn (array $one): array => [...$one, 'photo' => $one['photo'] === null ? null : url($one['photo'])], $page['homes'])];
    }
}
