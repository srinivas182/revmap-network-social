<?php

declare(strict_types=1);

namespace Tests\Fixtures\Modules\Receiver;

use App\Platform\Events\RecordedEvent;
use RuntimeException;

final class CountSales
{
    /** @var list<int> */
    public static array $homes = [];

    public static bool $broken = false;

    public function handle(RecordedEvent $event): void
    {
        if (self::$broken) {
            throw new RuntimeException('Broken on purpose');
        }

        self::$homes[] = $event->payload['home'];
    }
}
