<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Platform\Events\RecordedEvent;

final readonly class OnPaid
{
    public function __construct(private Shop $shop, private Early $early) {}

    public function handle(RecordedEvent $event): void
    {
        $what = $event->payload;

        foreach (in_array($what['kind'], ['boost', 'featured', 'early'], true) ? $what['lines'] : [] as $line) {
            if ($what['kind'] !== 'early') {
                $this->shop->start($what['kind'], $line, (int) $what['bill'], $what['by'] ?? $what['user_id']);
            } elseif (($user = $what['by'] ?? $what['user_id']) !== null) {
                $this->early->paid((int) $user, (int) $line['days'], (int) $what['bill']);
            }
        }
    }
}
