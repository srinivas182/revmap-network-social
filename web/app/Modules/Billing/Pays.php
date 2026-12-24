<?php

declare(strict_types=1);

namespace App\Modules\Billing;

/** How a listing package is paid. */
enum Pays: string
{
    case Once = 'once';
    case Staged = 'staged';
    case Daily = 'daily';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'All at the start', self::Staged => 'Part now, the rest later', self::Daily => 'Part now, the rest by the day',
        };
    }
}
