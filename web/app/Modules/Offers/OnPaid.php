<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Platform\Events\RecordedEvent;

final readonly class OnPaid
{
    public function __construct(private Plans $plans) {}

    public function handle(RecordedEvent $event): void
    {
        $what = $event->payload;

        foreach ($what['kind'] === 'offers' ? $what['lines'] : [] as $line) {
            $line['subject'] === null || $this->plans->start((int) $line['subject'], $line['product'], (string) $line['name'], (int) $line['days'], (int) $line['amount'], (int) $what['bill']);
        }
    }
}
