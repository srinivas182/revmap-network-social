<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Settings\Settings;

/** What a person at SRE should look at before a payment goes. */
final readonly class Signs
{
    public function __construct(private Settings $settings, private Ledger $ledger) {}

    /** @return list<array{title: string, tone: string}> */
    public function of(Withdrawal $one): array
    {
        $year = $one->to['statement'] === 'hobby' ? (int) Withdrawal::query()->where('user_id', $one->user_id)->whereNotIn('status', ['cancelled', 'failed'])->where('created_at', '>=', Tax::yearStart())->sum('gross') : 0;

        return array_values(array_filter([
            $this->ledger->of($one->user_id)[Account::Ready->value] < 0 ? ['title' => 'Wallet is below zero', 'tone' => 'bad'] : null,
            Profile::query()->where('bank_mark', $one->bank_mark)->where('user_id', '<>', $one->user_id)->exists() ? ['title' => 'Shares a bank account', 'tone' => 'bad'] : null,
            $year > (int) $this->settings->get('payouts.hobby-look') * 100 ? ['title' => 'Earns a lot for a hobby', 'tone' => 'warn'] : null,
            $one->net >= (int) $this->settings->get('payouts.large') * 100 ? ['title' => 'Large', 'tone' => 'warn'] : null,
            Withdrawal::query()->where('user_id', $one->user_id)->where('status', 'paid')->where('bank_mark', $one->bank_mark)->doesntExist() ? ['title' => 'First to this account', 'tone' => 'info'] : null,
        ]));
    }
}
