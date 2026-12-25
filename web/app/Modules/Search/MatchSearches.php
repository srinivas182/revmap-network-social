<?php

declare(strict_types=1);

namespace App\Modules\Search;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class MatchSearches implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public readonly int $listingId)
    {
        $this->onQueue('events');
    }

    public function handle(Alerts $alerts): void
    {
        $alerts->match($this->listingId);
    }
}
