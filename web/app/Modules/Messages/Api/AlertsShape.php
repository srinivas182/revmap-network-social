<?php

declare(strict_types=1);

namespace App\Modules\Messages\Api;

use App\Platform\Api\Shape;

final class AlertsShape implements Shape
{
    public function of(array $page): array
    {
        parse_str((string) parse_url((string) ($page['older'] ?? ''), PHP_URL_QUERY), $older);

        return [
            'alerts' => array_map(fn (array $one): array => array_intersect_key($one, array_flip(['id', 'kind', 'title', 'words', 'at', 'isNew'])), $page['alerts']), 'older' => $older['cursor'] ?? null,
            'kinds' => array_map(fn (array $one): array => ['key' => $one['key'], 'label' => $one['label'], 'about' => $one['key'] === 'chat' ? 'At once, when someone writes to you' : $one['about'], 'push' => $one['push']], $page['kinds']), 'quiet' => ['from' => $page['quiet']['from'], 'to' => $page['quiet']['to']],
        ];
    }
}
