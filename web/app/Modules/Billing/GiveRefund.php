<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Platform\Work\SensitiveChange;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sends money back, after a second person agreed when it is a larger amount. */
final class GiveRefund implements SensitiveChange
{
    public function __construct(private readonly Refunds $refunds) {}

    public function apply(array $data, User $asker): string
    {
        return DB::transaction(function () use ($data, $asker): string {
            $bill = Bill::query()->whereKey((int) $data['bill'])->firstOrFail();

            try {
                $refund = $this->refunds->give($bill, (int) $data['amount'], (string) $data['reason'], $asker, (bool) $data['stop']);
            } catch (ValidationException $problem) {
                // The bill changed while the question waited.
                abort(409, $problem->getMessage());
            }

            RefundAsk::query()->where(['bill_id' => $bill->id, 'status' => 'waiting'])->update(['status' => 'given', 'answer' => $data['reason'], 'decided_by' => $asker->id, 'decided_at' => now()]);

            return Bill::money($refund->amount).' is on its way back.';
        });
    }
}
