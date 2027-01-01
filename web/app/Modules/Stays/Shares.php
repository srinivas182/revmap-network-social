<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who gets a part of what an owner really paid to SRE: the person who introduced the owner, and the people above, as many levels as HQ sets.
 * It is a part of our fee and never of a booking. Money that goes back takes the parts back too.
 */
final readonly class Shares
{
    public function __construct(private Receipts $receipts, private Ledger $ledger, private Settings $settings) {}

    /** @return array<int, int> level => hundredths of a percent */
    public function levels(): array
    {
        $levels = [];
        $sum = 0;

        foreach (explode(',', (string) $this->settings->get('stays.share-levels')) as $at => $percent) {
            $share = (int) round((float) trim($percent) * 100);
            $sum += $share;

            // A typing mistake never gives away more than came in.
            if ($share <= 0 || $sum > 10_000) {
                break;
            }

            $levels[$at + 1] = $share;
        }

        return $levels;
    }

    public function look(int $billId): void
    {
        $receipt = $this->receipts->find($billId);
        $order = $receipt?->kind === 'stay' ? Order::query()->find($receipt->lines[0]['subject'] ?? null) : null;

        if ($receipt === null || $order === null) {
            return;
        }

        DB::transaction(function () use ($receipt, $order, $billId): void {
            $isNew = DB::table('stay_payments')->insertOrIgnore(['stay_order_id' => $order->id, 'bill_id' => $billId, 'paid_at' => $receipt->at, 'ready_at' => $receipt->at->addDays((int) $this->settings->get('stays.wait-days'))]) === 1;
            $payment = DB::table('stay_payments')->where('bill_id', $billId)->lockForUpdate()->first();
            assert($payment instanceof stdClass);
            $payment->divided = $receipt->isDisputed ? 0 : max(0, $receipt->total - $receipt->back);
            DB::table('stay_payments')->where('id', $payment->id)->update(['divided' => $payment->divided]);
            // Who gets what is settled on the day of the payment. A later change of the levels never touches it.
            $isNew && $this->choose((int) $payment->id, $order->user_id);
            $this->divide($payment);
        });
    }

    /** What had to wait is ready now. */
    public function settle(): int
    {
        return DB::table('stay_payments')->whereBetween('ready_at', [now()->subDays(3), now()])->get()->each(fn (stdClass $one) => DB::transaction(fn () => $this->divide($one)))->count();
    }

    private function choose(int $paymentId, int $userId): void
    {
        $seen = [$userId];
        $person = User::query()->whereKey($userId)->value('introduced_by');

        foreach ($this->levels() as $level => $share) {
            $user = $person === null || in_array((int) $person, $seen, true) ? null : User::query()->whereKey((int) $person)->first();
            $seen[] = (int) $person;
            $mayHave = $user !== null && $user->suspended_at === null && $user->closes_at === null && ! $user->is_staff;
            DB::table('stay_parts')->insert(['stay_payment_id' => $paymentId, 'level' => $level, 'user_id' => $mayHave ? $user->id : null, 'share' => $share]);
            $person = $user?->introduced_by;
        }
    }

    private function divide(stdClass $payment): void
    {
        $account = now()->gte((string) $payment->ready_at) ? Account::Ready : Account::Pending;
        $divided = (int) $payment->divided;
        $balances = [new Balance(Account::Customers, -$divided)];
        $given = 0;

        foreach (DB::table('stay_parts')->where('stay_payment_id', $payment->id)->orderBy('level')->get() as $part) {
            $cents = $part->user_id === null ? 0 : intdiv($divided * (int) $part->share, 10_000);
            DB::table('stay_parts')->where('id', $part->id)->update(['cents' => $cents]);

            if ($cents > 0) {
                $given += $cents;
                $balances[] = new Balance($account, $cents, (int) $part->user_id, (int) $part->level === 1 ? 'Somebody you invited paid for a stay' : 'Somebody in your network paid for a stay');
            }
        }

        $this->ledger->stand("stay:{$payment->id}", [...$balances, new Balance(Account::Sre, $divided - $given)], 'referral', 'Stay paid');
    }
}
