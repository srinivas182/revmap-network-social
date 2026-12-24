<?php

declare(strict_types=1);

namespace App\Platform\Support;

/** The clock where a home is. An open home in Perth is at Perth time, wherever the reader sits. */
final class HomeTime
{
    public static function zone(?string $state): string
    {
        return ['QLD' => 'Australia/Brisbane', 'WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin', 'TAS' => 'Australia/Hobart'][$state] ?? 'Australia/Melbourne';
    }
}
