<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Platform\Events\RecordedEvent;

/** Credits that were bought, or that came with a package. */
final class OnPaid
{
    public function __construct(private readonly Credits $credits) {}

    public function handle(RecordedEvent $event): void
    {
        $count = array_sum(array_column($event->payload['lines'], 'credits'));
        $by = User::query()->whereKey($event->payload['by'] ?? $event->payload['user_id'])->first();

        if ($count > 0 && $by !== null) {
            $this->credits->add($this->credits->purse($by, $event->payload['agency_id']), $count, $event->payload['kind'] === 'credits' ? "Bought by {$by->name}" : 'Came with your package', $by);
        }
    }
}
