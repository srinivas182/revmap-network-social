<?php

declare(strict_types=1);

namespace App\Modules\People\Api;

use App\Platform\Api\Shape;

final class RolesShape implements Shape
{
    public function of(array $page): array
    {
        $pick = fn (array $one, array $keys): array => array_combine($keys, array_map(fn (string $key): mixed => $one[$key], $keys));

        return [
            'mine' => array_map(fn (array $one): array => $pick($one, ['id', 'key', 'label', 'agency', 'purpose', 'can', 'status', 'isOpen', 'isNow', 'waiting', 'first', 'needs', 'href']), $page['mine']),
            'open' => array_map(fn (array $one): array => $pick($one, ['key', 'label', 'purpose', 'checked']), $page['open']),
        ];
    }
}
