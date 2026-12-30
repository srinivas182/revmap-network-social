<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class Refunds
{
    public function __construct(private readonly Book $book, private readonly Audit $audit, private readonly EventRecorder $events) {}

    /**
     * @param  bool  $stop  also ends the later payments of the homes on it
     * @param  int|null  $line  the home on the invoice it is for, when it is for one
     */
    public function give(Bill $bill, int $amount, string $reason, ?User $by, bool $stop = false, ?int $line = null): Refund
    {
        return DB::transaction(function () use ($bill, $amount, $reason, $by, $stop, $line): Refund {
            $bill = Bill::query()->lockForUpdate()->findOrFail($bill->id);

            if ($bill->status !== 'paid' || $bill->intent === null || $amount < 1 || $amount > $bill->total - $bill->refunded) {
                throw ValidationException::withMessages(['amount' => 'The most you can give back is '.Bill::money(max(0, $bill->total - $bill->refunded)).'.']);
            }

            $bill->update(['refunded' => $bill->refunded + $amount]);
            $refund = $bill->refunds()->create(['number' => Book::number('refund'), 'user_id' => $by?->id, 'amount' => $amount, 'gst' => $bill->gst === 0 ? 0 : $this->book->gst($amount), 'reason' => $reason, 'bill_line_id' => $line]);

            if ($stop) {
                FeePlan::query()->whereIn('bill_line_id', $bill->lines()->select('id'))->each(function (FeePlan $plan): void {
                    $plan->parts()->where('status', 'waiting')->update(['status' => 'dropped']);
                    $plan->update(['status' => 'done']);
                });
            }

            $this->audit->record('bill.refunded', "bill:{$bill->id}", after: ['number' => $bill->number, 'amount' => Bill::money($amount), 'later' => $stop ? 'stopped' : 'kept'], reason: $reason);
            $this->events->record(new ReceiptChanged($bill->id));
            SendRefund::dispatch($refund->id)->afterCommit();

            return $refund;
        });
    }

    public function done(Refund $refund, string $status, ?string $problem): void
    {
        DB::transaction(function () use ($refund, $status, $problem): void {
            $refund = Refund::query()->lockForUpdate()->findOrFail($refund->id);
            $now = match ($status) {
                'succeeded' => 'done', 'failed', 'canceled' => 'failed', default => 'waiting'
            };

            if ($refund->status === 'failed' || $now === $refund->status) {
                return;
            }

            $refund->update(['status' => $now, 'problem' => $problem]);
            // It did not leave, so it can be given again.
            if ($now === 'failed') {
                $refund->bill()->lockForUpdate()->firstOrFail()->decrement('refunded', $refund->amount);
                $this->events->record(new ReceiptChanged($refund->bill_id));
            }
        });
    }
}
