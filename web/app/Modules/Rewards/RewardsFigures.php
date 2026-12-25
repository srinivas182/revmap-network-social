<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Reports\Check;
use App\Platform\Reports\ProvidesFigures;

/** Rewards begin with a payment. This looks if the payment, the reward and the ledger say the same. */
final readonly class RewardsFigures implements ProvidesFigures
{
    private const MOST = 1000;

    public function __construct(private Receipts $receipts, private Ledger $ledger) {}

    public function figures(array $months): array
    {
        return [];
    }

    public function checks(): array
    {
        $wrong = [];
        $total = 0;

        foreach (Source::query()->orderByDesc('id')->limit(self::MOST)->get() as $one) {
            $receipt = $this->receipts->find($one->bill_id);
            $total++;

            if ($receipt === null || $receipt->back !== 0 && $one->back === 0 || $this->ledger->standing("source:{$one->id}", Account::Customers) !== -($one->amount - $one->back)) {
                $wrong[] = $one->about;
            }
        }

        return [new Check('Payments and the ledger', $wrong === [], $wrong === [] ? ($total === 0 ? 'No payment has rewards yet.' : number_format($total).' payments with rewards. Each one has the same amount in the ledger.') : count($wrong).' payments differ. The first: '.$wrong[0].'.', '/admin/ledger')];
    }
}
