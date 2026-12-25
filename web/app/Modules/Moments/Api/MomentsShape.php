<?php

declare(strict_types=1);

namespace App\Modules\Moments\Api;

use App\Platform\Api\Shape;

final class MomentsShape implements Shape
{
    public function of(array $page): array
    {
        return ['moments' => array_map(fn (array $one): array => array_intersect_key($one, array_flip(['id', 'kind', 'tag', 'title', 'words', 'path', 'address', 'isShared', 'at', 'photo'])), $page['moments']), 'kinds' => $page['kinds']];
    }
}
