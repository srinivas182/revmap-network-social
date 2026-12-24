<?php

declare(strict_types=1);

namespace App\Modules\Search;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshHomes implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @param list<int> $ids */
    public function __construct(public readonly array $ids) {}

    public function handle(Indexer $indexer): void
    {
        foreach ($this->ids as $id) {
            $indexer->refresh($id);
        }
    }
}
