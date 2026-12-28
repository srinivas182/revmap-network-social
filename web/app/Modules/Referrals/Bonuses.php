<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Billing\Contracts\Invoices;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * The seller bonus. The agent agrees to a part of the sold price. When the home is sold they get an invoice, and only
 * money that really came in is divided: over the person who sent the seller and the people above them, eight levels at most.
 * Nobody is ever paid for bringing members, only for a home that was sold.
 */
final readonly class Bonuses
{
    public const LEVELS = 8;

    /** All of it, in hundredths of a percent. */
    public const WHOLE = 10000;

    private const DUE_DAYS = 14;

    public function __construct(private Features $features, private Settings $settings, private Invoices $invoices, private Receipts $receipts, private Ledger $ledger, private AgencyDirectory $agencies) {}

    public function isOn(): bool
    {
        return $this->features->enabled('referrals.bonus');
    }

    /** The lowest part of the sold price an agent can agree to, in hundredths of a percent. */
    public function least(): int
    {
        return (int) $this->settings->get('referrals.least');
    }

    /** @return array<int, int> level => share */
    public function levels(): array
    {
        return DB::table('bonus_levels')->orderBy('level')->pluck('share', 'level')->map(fn (mixed $one): int => (int) $one)->all();
    }

    /** The home is sold: one invoice, once. */
    public function sold(Referral $one, int $price): void
    {
        if (! $this->isOn() || ! $one->kind->goesToSre() || $one->rate === null || $one->agent_id === null) {
            return;
        }

        $bonus = SellerBonus::query()->firstOrNew(['referral_id' => $one->id]);

        if (in_array($bonus->status, ['billed', 'paid'], true) && $bonus->exists) {
            return;
        }

        $bonus->fill(['price' => $price, 'rate' => $one->rate, 'amount' => intdiv($price * 100 * $one->rate + 5000, self::WHOLE), 'status' => 'waiting', 'bill_id' => null])->save();
        // Without a sold price it waits, and SRE sees that in the list.
        $this->bill($bonus);
    }

    /** Also tried again each night, for one that could not be written on the day. */
    public function bill(SellerBonus $bonus): bool
    {
        $one = $bonus->referral;
        $agent = User::query()->find($one->agent_id);

        if ($agent === null || $bonus->status !== 'waiting' || $bonus->price <= 0) {
            return false;
        }

        $name = $one->agency_id === null ? '' : ($this->agencies->names([$one->agency_id])[$one->agency_id] ?? 'Agency');
        $id = $this->invoices->raise($agent, $one->agency_id, $name, "Referral fee for the sale of {$one->place()}: ".self::percent($bonus->rate).' of $'.number_format($bonus->price), $bonus->amount, $one->id, self::DUE_DAYS);

        return $id !== null && $bonus->update(['bill_id' => $id, 'status' => 'billed']);
    }

    /** The sale fell through. An invoice that was paid already stays, and a person at SRE gives it back. */
    public function fellThrough(Referral $one): void
    {
        $bonus = SellerBonus::query()->where('referral_id', $one->id)->first();
        $bonus !== null && ($bonus->status === 'waiting' || ($bonus->status === 'billed' && $bonus->bill_id !== null && $this->invoices->cancel($bonus->bill_id))) && $bonus->update(['status' => 'cancelled']);
    }

    /** Money came in, or went back. What stands in the books always follows what is really there. */
    public function look(int $billId): void
    {
        $bonus = SellerBonus::query()->where('bill_id', $billId)->first();
        $receipt = $bonus === null ? null : $this->receipts->find($billId);

        if ($bonus === null || $receipt === null) {
            return;
        }

        DB::transaction(function () use ($bonus, $receipt): void {
            $isFirst = $bonus->paid_at === null;
            $bonus->update(['status' => 'paid', 'paid_at' => $bonus->paid_at ?? $receipt->at, 'ready_at' => $bonus->ready_at ?? $receipt->at->addDays((int) $this->settings->get('referrals.wait-days')), 'divided' => max(0, $receipt->isDisputed ? 0 : $receipt->total - $receipt->back)]);
            // Who gets what is settled on the day of the payment. A later change of the levels never touches it.
            $isFirst && $this->choose($bonus);
            $this->divide($bonus);
        });
    }

    private function choose(SellerBonus $bonus): void
    {
        $person = $bonus->referral->user_id;
        $seen = [];

        foreach ($this->levels() as $level => $share) {
            $user = $person === null || in_array($person, $seen, true) ? null : User::query()->find($person);
            $seen[] = $person;
            // An account that is closed or stopped gets nothing, and the ones above it keep their own level.
            $mayHave = $user !== null && $user->suspended_at === null && $user->closes_at === null && ! $user->is_staff && $user->id !== $bonus->referral->agent_id;
            DB::table('seller_bonus_parts')->insert(['seller_bonus_id' => $bonus->id, 'level' => $level, 'user_id' => $mayHave ? $user->id : null, 'share' => $share]);
            $person = $user?->introduced_by;
        }
    }

    private function divide(SellerBonus $bonus): void
    {
        $isReady = $bonus->ready_at !== null && $bonus->ready_at->isPast();
        $balances = [new Balance(Account::Customers, -$bonus->divided)];
        $given = 0;
        $place = $bonus->referral->place();

        foreach (DB::table('seller_bonus_parts')->where('seller_bonus_id', $bonus->id)->orderBy('level')->get() as $part) {
            // Always down, so the parts can never be more than what came in.
            $cents = $part->user_id === null ? 0 : intdiv($bonus->divided * (int) $part->share, self::WHOLE);
            DB::table('seller_bonus_parts')->where('id', $part->id)->update(['cents' => $cents]);

            if ($cents > 0) {
                $given += $cents;
                $balances[] = new Balance($isReady ? Account::Ready : Account::Pending, $cents, (int) $part->user_id, (int) $part->level === 1 ? "You referred the seller of {$place}" : 'Somebody in your network referred a seller');
            }
        }

        // Until the lawyer and Wes agree, the parts are only shown, and nothing comes into a wallet.
        $this->features->enabled('referrals.pay') && $this->ledger->stand("seller-bonus:{$bonus->id}", [...$balances, new Balance(Account::Sre, $bonus->divided - $given)], 'referral', mb_substr("Seller bonus: {$place}", 0, 300));
    }

    /** What had to wait is ready now, and what had no invoice gets one. */
    public function settle(): int
    {
        SellerBonus::query()->with('referral')->where('status', 'waiting')->limit(200)->get()->each($this->bill(...));

        return SellerBonus::query()->with('referral')->where('status', 'paid')->whereBetween('ready_at', [now()->subDays(3), now()])->get()->each(fn (SellerBonus $one) => DB::transaction(fn () => $this->divide($one)))->count();
    }

    public static function percent(int $hundredths): string
    {
        return rtrim(rtrim(number_format($hundredths / 100, 2), '0'), '.').'%';
    }
}
