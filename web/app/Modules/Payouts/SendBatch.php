<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/** Starts an agreed batch in its own way. It may stop anywhere and start again, and never pays twice. */
final class SendBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    public int $timeout = 240;

    /** @var list<int> */
    public array $backoff = [30, 60, 300, 900, 1800, 3600];

    public function __construct(public readonly int $batchId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("payout-{$this->batchId}"))->releaseAfter(60)->expireAfter(300)];
    }

    public function handle(Ways $ways, Cashier $cashier): void
    {
        $batch = Batch::query()->findOrFail($this->batchId);

        // Someone may have switched payments off after the last yes. Then it waits as it is.
        if ($batch->status !== 'sending' || $cashier->missing($batch->way) !== []) {
            return;
        }

        try {
            $ways->get($batch->way)->send($batch);
        } catch (Refused $problem) {
            $batch->update(['status' => 'stuck', 'problem' => mb_substr($problem->getMessage(), 0, 500)]);
        }
    }

    /** After all tries. The next press on Try again starts where it stopped. */
    public function failed(?Throwable $problem): void
    {
        Batch::query()->whereKey($this->batchId)->where('status', 'sending')->update(['status' => 'stuck', 'problem' => 'The other side does not answer. Try again later. Nobody is paid twice.']);
    }
}
