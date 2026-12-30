<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Console\Command;

/** Asks how far each payment is. Also after it arrived: a bank can send money back days later. */
final class FollowPayments extends Command
{
    protected $signature = 'payouts:follow {--late : also look at what arrived in the last three weeks}';

    protected $description = 'Follow payments until they are in the bank';

    public function handle(Ways $ways, Cashier $cashier): int
    {
        // The queue may have been emptied. The batch itself knows that it still has to go.
        Batch::query()->where('status', 'sending')->where('updated_at', '<', now()->subHour())->pluck('id')->each(fn (int $id) => SendBatch::dispatch($id));

        foreach (Batch::query()->where('status', 'sent')->orderBy('id')->get() as $batch) {
            if ($ways->isOn($batch->way)) {
                try {
                    $ways->get($batch->way)->follow($batch);
                    $batch->problem === null || $batch->update(['problem' => null]);
                } catch (Refused $problem) {
                    $batch->update(['problem' => mb_substr($problem->getMessage(), 0, 500)]);
                } catch (\Throwable $error) {
                    report($error);
                }
            }

            $cashier->close($batch);
        }

        if ($this->option('late') && $ways->isOn('stripe')) {
            foreach (Withdrawal::query()->where('way', 'stripe')->where('status', 'paid')->where('paid_at', '>', now()->subWeeks(3))->lazyById(200) as $one) {
                rescue(fn () => $ways->get('stripe')->late($one));
            }
        }

        return self::SUCCESS;
    }
}
