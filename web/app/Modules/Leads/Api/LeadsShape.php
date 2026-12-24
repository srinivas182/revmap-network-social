<?php

declare(strict_types=1);

namespace App\Modules\Leads\Api;

use App\Platform\Api\Shape;

final class LeadsShape implements Shape
{
    public function of(array $page): array
    {
        return ['stages' => $page['stages'], 'leads' => array_map(self::card(...), $page['leads']), 'numbers' => $page['numbers'], 'lateHours' => $page['lateHours']];
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    public static function card(array $one): array
    {
        return array_combine($keys = ['id', 'stage', 'kind', 'name', 'about', 'phone', 'heat', 'score', 'why', 'at', 'waiting', 'late', 'value', 'remindAt', 'agent'], array_map(fn (string $key): mixed => $one[$key], $keys));
    }
}
