<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Account;
use App\Platform\Reports\Check;
use App\Platform\Reports\Figure;
use App\Platform\Reports\Months;
use App\Platform\Reports\ProvidesFigures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Rewards come straight from the ledger, so a report can never say something else. */
final readonly class LedgerFigures implements ProvidesFigures
{
    public function __construct(private Books $books) {}

    public function figures(array $months): array
    {
        $lines = fn (string ...$accounts): Builder => DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->whereIn('account', $accounts);
        // What is ready, on its way and paid. Money that moves from one to the next does not count twice.
        $earned = ['ready', 'leaving', 'paid', 'withheld'];
        $owed = array_column(array_filter(Account::cases(), fn (Account $one): bool => $one->isOwed()), 'value');
        $stand = (int) $lines(...$owed)->where('at', '<', CarbonImmutable::parse("{$months[0]}-01", 'Australia/Melbourne')->utc())->sum('cents');
        $moved = Months::of($lines(...$owed), 'at', $months, 'sum(cents)');
        $balance = [];

        foreach ($months as $month) {
            $balance[$month] = $stand += $moved[$month];
        }

        return [
            new Figure('Rewards', 'Earned by members', Months::of($lines(...$earned), 'at', $months, 'sum(cents)'), 'The ledger', 'cents', href: '/admin/ledger'),
            new Figure('Rewards', 'Paid out to members', Months::of($lines('paid'), 'at', $months, 'sum(cents)'), 'The ledger', 'cents', href: '/admin/ledger'),
            new Figure('Rewards', 'Still owed at the end of the month', $balance, 'The ledger', 'cents', 'last', '/admin/ledger', true),
        ];
    }

    public function checks(): array
    {
        $proof = $this->books->prove();

        return [new Check('The ledger proves itself', $proof['problems'] === [], $proof['problems'][0] ?? number_format($proof['postings']).' postings read again. Every one adds up, and none was changed.', '/admin/ledger')];
    }
}
