<?php

declare(strict_types=1);

namespace App\Modules\Payouts\Api;

use App\Platform\Api\Shape;

final class PayoutShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page, array_flip(['available', 'leaving', 'least', 'most', 'days', 'year', 'details', 'payments']));
    }
}
