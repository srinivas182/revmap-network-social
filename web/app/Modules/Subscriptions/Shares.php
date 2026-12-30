<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who gets a part of a subscription that is really paid: the person who invited the agent, and five levels above.
 * Free days bring nobody anything. Money that goes back takes the parts back too.
 */
final readonly class Shares
{
    public const LEVELS = 6;

    public const WHOLE = 10000;

    public function __construct(private Receipts $receipts, private Ledger $ledger, private Settings $settings, private Features $features) {}

    /** @return array<int, int> level => share */
    public function levels(): array
    {
        return DB::table('subscription_levels')->orderBy('level')->pluck('share', 'level')->map(fn (mixed $one): int => (int) $one)->all();
    }

    public function look(int $billId): void
    {
        $receipt = $this->receipts->find($billId);
        $subject = $receipt?->kind === 'member' ? ($receipt->lines[0]['subject'] ?? null) : null;
        $one = $subject === null ? null : Subscription::query()->find($subject);

        if ($receipt === null || $one === null) {
            return;
        }

        DB::transaction(function () use ($receipt, $one, $billId): void {
            $isNew = DB::table('subscription_payments')->insertOrIgnore(['subscription_id' => $one->id, 'bill_id' => $billId, 'paid_at' => $receipt->at, 'ready_at' => $receipt->at->addDays((int) $this->settings->get('subscriptions.wait-days'))]) === 1;
            $payment = DB::table('subscription_payments')->where('bill_id', $billId)->lockForUpdate()->first();
            assert($payment instanceof stdClass);
            $payment->divided = $receipt->isDisputed ? 0 : max(0, $receipt->total - $receipt->back);
            DB::table('subscription_payments')->where('id', $payment->id)->update(['divided' => $payment->divided]);
            // Who gets what is settled on the day of the payment. A later change of the levels never touches it.
            $isNew && $this->choose((int) $payment->id, $one->user_id, $this->of($one->plan));
            $this->divide($payment);
        });
    }

    /** @return array<int, int> level => share, of this plan when it has its own */
    public function of(?Plan $plan): array
    {
        $own = $plan?->split;

        if ($own === null) {
            return $this->levels();
        }

        $all = [];

        foreach ($own['levels'] as $at => $share) {
            $all[$at + 1] = intdiv($own['commission'] * $share, self::WHOLE);
        }

        return $all;
    }

    /** @param array<int, int> $levels */
    private function choose(int $paymentId, int $userId, array $levels): void
    {
        $seen = [$userId];
        $person = User::query()->whereKey($userId)->value('introduced_by');

        foreach ($levels as $level => $share) {
            $user = $person === null || in_array((int) $person, $seen, true) ? null : User::query()->whereKey((int) $person)->first();
            $seen[] = (int) $person;
            $mayHave = $user !== null && $user->suspended_at === null && $user->closes_at === null && ! $user->is_staff;
            DB::table('subscription_parts')->insert(['subscription_payment_id' => $paymentId, 'level' => $level, 'user_id' => $mayHave ? $user->id : null, 'share' => $share]);
            $person = $user?->introduced_by;
        }
    }

    private function divide(stdClass $payment): void
    {
        $isReady = now()->gte((string) $payment->ready_at);
        $divided = (int) $payment->divided;
        $balances = [new Balance(Account::Customers, -$divided)];
        $given = 0;

        foreach (DB::table('subscription_parts')->where('subscription_payment_id', $payment->id)->orderBy('level')->get() as $part) {
            $cents = $part->user_id === null ? 0 : intdiv($divided * (int) $part->share, self::WHOLE);
            DB::table('subscription_parts')->where('id', $part->id)->update(['cents' => $cents]);

            if ($cents > 0) {
                $given += $cents;
                $balances[] = new Balance($isReady ? Account::Ready : Account::Pending, $cents, (int) $part->user_id, (int) $part->level === 1 ? 'Somebody you invited paid a subscription' : 'Somebody in your network paid a subscription');
            }
        }

        $this->features->enabled('subscriptions.pay') && $this->ledger->stand("subscription:{$payment->id}", [...$balances, new Balance(Account::Sre, $divided - $given)], 'referral', 'Subscription paid');
    }

    /** What had to wait is ready now. */
    public function settle(): int
    {
        return DB::table('subscription_payments')->whereBetween('ready_at', [now()->subDays(3), now()])->get()->each(fn (stdClass $one) => DB::transaction(fn () => $this->divide($one)))->count();
    }
}
