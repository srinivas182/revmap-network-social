<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Console\Command;

/** Asks how far each payment is. Also after it arrived: a bank can send money back days later. */
final class FollowPayments extends Command
{
    protected $signature = 'payouts:follow {--late : also look at what arrived in the last three weeks}';

    protected $description = 'Follow payments until they are in the bank';

    public function handle(Airwallex $bank, Cashier $cashier): int
    {
        if ($cashier->missing() !== []) {
            return self::SUCCESS;
        }

        // The queue may have been emptied. The batch itself knows that it still has to go.
        Batch::query()->where('status', 'sending')->where('updated_at', '<', now()->subHour())->pluck('id')->each(fn (int $id) => SendBatch::dispatch($id));

        foreach (Batch::query()->where('status', 'sent')->orderBy('id')->get() as $batch) {
            rescue(fn () => $this->follow($batch, $bank, $cashier));
        }

        if ($this->option('late')) {
            foreach (Withdrawal::query()->where('status', 'paid')->whereNotNull('transfer_id')->where('paid_at', '>', now()->subWeeks(3))->lazyById(200) as $one) {
                rescue(fn () => $this->look($one, $bank, $cashier));
            }
        }

        return self::SUCCESS;
    }

    private function follow(Batch $batch, Airwallex $bank, Cashier $cashier): void
    {
        $open = $batch->withdrawals()->where('status', 'sent')->get();

        if ($open->contains('transfer_id', null)) {
            $items = $bank->items((string) $batch->outside_id);

            foreach ($open->whereNull('transfer_id') as $one) {
                $item = $items[$one->request_id] ?? null;

                if (($item['status'] ?? '') === 'BOOKING_FAILED') {
                    $cashier->fail($one, 'The bank could not take this payment. Please check your bank details.');
                } elseif (filled($item['transfer_id'] ?? null)) {
                    $one->update(['transfer_id' => (string) $item['transfer_id']]);
                }
            }
        }

        foreach ($batch->withdrawals()->where('status', 'sent')->whereNotNull('transfer_id')->get() as $one) {
            $this->look($one, $bank, $cashier);
        }

        $state = (string) ($bank->batch((string) $batch->outside_id)['status'] ?? '');
        $batch->update(['problem' => match ($state) {
            'APPROVAL_REJECTED', 'APPROVAL_BLOCKED', 'APPROVAL_RECALLED' => 'Someone stopped this inside Airwallex. Open Airwallex to see why.', 'IN_APPROVAL' => 'Airwallex waits for a yes in its own app.',
            'OVERDUE', 'FAILED' => 'There is not enough money in the Airwallex account, or it could not be taken.', default => null,
        }]);

        if ($batch->withdrawals()->where('status', 'sent')->doesntExist()) {
            $batch->update(['status' => 'done', 'done_at' => now(), 'problem' => null]);
        }
    }

    private function look(Withdrawal $one, Airwallex $bank, Cashier $cashier): void
    {
        $found = $bank->transfer((string) $one->transfer_id);

        match ((string) ($found['status'] ?? '')) {
            'PAID' => $cashier->arrived($one),
            'FAILED', 'CANCELLED' => $cashier->fail($one, 'The bank sent the money back. Please check the BSB, the number and the name.'),
            default => null,
        };
    }
}
