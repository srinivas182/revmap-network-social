<?php

declare(strict_types=1);

namespace App\Modules\People\Api;

use App\Platform\Api\Shape;

final class TodayShape implements Shape
{
    public function of(array $page): array
    {
        return [
            'firstName' => $page['firstName'],
            'kpis' => array_map(fn (array $one): array => ['label' => $one['label'], 'value' => $one['value'], 'note' => $one['note'], 'tone' => $one['tone'], 'href' => $one['href'], 'trend' => $one['trend']], $page['kpis']),
            'tasks' => array_map(fn (array $one): array => ['title' => $one['title'], 'detail' => $one['detail'], 'action' => $one['action'], 'href' => $one['href'], 'tone' => $one['tone']], $page['tasks']),
        ];
    }
}
