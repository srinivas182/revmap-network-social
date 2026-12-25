<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Api;

use App\Platform\Api\Shape;

final class WalletShape implements Shape
{
    public function of(array $page): array
    {
        return array_intersect_key($page, array_flip(['available', 'pending', 'check', 'paid', 'coming', 'rows', 'month', 'statements', 'leaving', 'canMove']));
    }
}
