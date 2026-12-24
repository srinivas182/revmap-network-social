<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use Illuminate\Support\Str;

/** Tells the ledger how each payment stands. The ledger writes only what changed. */
final class Books
{
    public function __construct(private readonly Ledger $ledger) {}

    public function post(Source $source, string $code, string $words, ?int $by = null): bool
    {
        $balances = [new Balance(Account::Customers, -($source->amount - $source->back))];
        $sre = 0;

        foreach ($source->rewards()->where('status', '<>', 'divided')->get() as $one) {
            $account = match ($one->status) {
                'waiting' => $one->user_id === null ? Account::Sharers : Account::Pending, 'check' => $one->user_id === null ? Account::Sharers : Account::Check, 'ready' => Account::Ready, default => null,
            };
            $account === null ? $sre += $one->left() : $balances[] = new Balance($account, $one->left(), $one->user_id, $one->user_id === null ? null : self::words($one, $source));
        }

        return $this->ledger->stand("source:{$source->id}", [...self::together($balances), new Balance(Account::Sre, $sre)], $code, mb_substr("{$words}: {$source->about}", 0, 300), $by);
    }

    /** What the member reads. An introducer hears who paid, and not which home it was for. */
    public static function words(Reward $reward, Source $source): string
    {
        $product = Str::before($source->about, ', ');

        return match ($reward->who) {
            Who::Sharer => "You shared {$source->about}", Who::Introducer => rtrim($reward->why[0] ?? 'You introduced a customer', '.').", {$product}", default => "Someone you introduced brought a customer, {$product}",
        };
    }

    /**
     * One person can earn twice from one payment.
     *
     * @param  list<Balance>  $all
     * @return list<Balance>
     */
    private static function together(array $all): array
    {
        $sums = [];

        foreach ($all as $one) {
            $key = $one->account->value.':'.$one->userId;
            $sums[$key] = new Balance($one->account, $one->cents + ($sums[$key]->cents ?? 0), $one->userId, $sums[$key]->words ?? $one->words);
        }

        return array_values($sums);
    }
}
