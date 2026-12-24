<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Api;

use App\Platform\Api\Shape;

final class VisitShape implements Shape
{
    public function of(array $page): array
    {
        $visit = $page['visit'];

        return ['visit' => [...VisitsShape::card($visit), 'token' => $visit['token'], 'reason' => $visit['reason'], 'phone' => $visit['phone'], 'directions' => $visit['directions']], 'choices' => $page['choices']];
    }
}
