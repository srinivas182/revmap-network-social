<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Sends an agreed batch to the bank. It may stop anywhere and start again:
 * each time it first asks what Airwallex already has, and only adds what is missing.
 */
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

    public function handle(Airwallex $bank, Cashier $cashier): void
    {
        $batch = Batch::query()->findOrFail($this->batchId);

        // Someone may have switched payments off after the last yes. Then it waits as it is.
        if ($batch->status !== 'sending' || ! $cashier->canSend()) {
            return;
        }

        try {
            $this->send($batch, $bank, $cashier);
        } catch (Refused $problem) {
            $batch->update(['status' => 'stuck', 'problem' => $problem->getMessage()]);
        }
    }

    private function send(Batch $batch, Airwallex $bank, Cashier $cashier): void
    {
        if ($batch->outside_id === null) {
            $theirs = $bank->find($batch->request_id) ?? $bank->create($batch);
            $batch->update(['outside_id' => (string) $theirs['id']]);
        }

        $id = (string) $batch->outside_id;
        $isOpen = ($bank->batch($id)['status'] ?? '') === 'DRAFTING';

        if ($isOpen) {
            $this->fill($batch, $id, $bank, $cashier);

            if ($batch->withdrawals()->where('status', 'sending')->doesntExist()) {
                $batch->update(['status' => 'done', 'done_at' => now(), 'problem' => null]);

                return;
            }

            $bank->submit($id);
        }

        $batch->withdrawals()->where('status', 'sending')->update(['status' => 'sent', 'sent_at' => now()]);
        $batch->update(['status' => 'sent', 'sent_at' => now(), 'problem' => null]);
    }

    /** Puts in what is not there yet, takes out what the bank cannot pay, and counts everything again before it goes. */
    private function fill(Batch $batch, string $id, Airwallex $bank, Cashier $cashier): void
    {
        $ours = $batch->withdrawals()->where('status', 'sending')->orderBy('id')->get()->keyBy('request_id');
        $there = $bank->items($id);

        foreach ($ours->reject(fn (Withdrawal $one): bool => isset($there[$one->request_id]))->chunk(100) as $some) {
            $bank->add($id, array_values($some->all()));
        }

        $there = $bank->items($id);
        $bad = array_filter($there, fn (array $one): bool => ($one['status'] ?? '') === 'VALIDATION_FAILED');

        if ($bad !== []) {
            $bank->take($id, array_values(array_map(fn (array $one): string => (string) $one['id'], $bad)));

            foreach ($bad as $key => $one) {
                $ours->has($key) && $cashier->fail($ours[$key], 'The bank does not know this account. Please check the BSB, the number and the name.');
            }
        }

        $left = array_diff_key($there, $bad);
        // By our own number: a collection of models would leave out by id.
        $wanted = collect(array_diff_key($ours->all(), $bad));
        $sum = array_sum(array_map(fn (array $one): int => (int) round(((float) ($one['transfer_draft']['transfer_amount'] ?? $one['transfer_amount'] ?? 0)) * 100), $left));

        if (count($left) !== $wanted->count() || array_diff_key($left, $wanted->all()) !== [] || $sum !== (int) $wanted->sum('net')) {
            throw new Refused('What Airwallex has is not the same as what we want to pay. Nothing was sent. Look at both lists.');
        }
    }

    /** After all tries. The next press on Try again starts where it stopped. */
    public function failed(?Throwable $problem): void
    {
        Batch::query()->whereKey($this->batchId)->where('status', 'sending')->update(['status' => 'stuck', 'problem' => 'Airwallex does not answer. Try again later. Nobody is paid twice.']);
    }
}
