<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Modules\Ledger\Contracts\ComingMoney;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Ledger\Contracts\MoreComing;
use App\Platform\Features\Features;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What a member can take out, what comes, and every movement with its reason. */
final class WalletController
{
    public function index(#[CurrentUser] User $user, Ledger $ledger, ComingMoney $coming, Features $features): Response
    {
        $sums = $ledger->of($user->id);
        $month = Period::month();
        $six = array_map(fn (int $ago): Period => Period::month(CarbonImmutable::now(Period::ZONE)->startOfMonth()->subMonths($ago)), range(5, 0));

        return Inertia::render('ledger/wallet', [
            'available' => $sums['ready'], 'pending' => $sums['pending'], 'check' => $sums['check'], 'paid' => $sums['paid'], 'leaving' => $sums['leaving'], 'canMove' => $features->enabled('module.payouts', $user),
            'coming' => $this->coming($user->id, $coming), 'rows' => array_slice(array_reverse(Statement::of($user->id, $month)->rows), 0, 60), 'month' => $month->label,
            'months' => array_map(fn (Period $one): array => ['at' => $one->key, 'money' => array_sum(array_map(fn (array $row): int => $row['cents'], array_filter(Statement::of($user->id, $one)->rows, fn (array $row): bool => ! in_array($row['title'], ['Paid to you', 'Moved to your bank', 'Came back to your wallet'], true))))], $six),
            'statements' => $this->statements($user->id),
        ]);
    }

    /** @return list<array{title: string, about: string, cents: int, on: string|null, isHeld: bool}> the soonest first, and last what waits for a sale */
    private function coming(int $userId, ComingMoney $rewards): array
    {
        $all = $rewards->for($userId);

        foreach (app()->tagged(MoreComing::class) as $one) {
            assert($one instanceof MoreComing);
            $all = [...$all, ...$one->for($userId)];
        }

        usort($all, fn (array $a, array $b): int => [$a['isHeld'], $a['on'] === null, strtotime($a['on'] ?? 'now')] <=> [$b['isHeld'], $b['on'] === null, strtotime($b['on'] ?? 'now')]);

        return $all;
    }

    public function statement(#[CurrentUser] User $user, string $key): Response
    {
        $statement = Statement::of($user->id, Period::read($key) ?? abort(404));

        return Inertia::render('ledger/statement', ['statementKey' => $key, 'label' => $statement->period->label, 'isOver' => $statement->period->isOver(), 'open' => $statement->open, 'close' => $statement->close, 'sums' => (object) $statement->sums, 'rows' => $statement->rows]);
    }

    public function pdf(#[CurrentUser] User $user, Paper $paper, string $key): HttpResponse
    {
        return $paper->pdf($user, Statement::of($user->id, Period::read($key) ?? abort(404)));
    }

    public function table(#[CurrentUser] User $user, string $key): StreamedResponse
    {
        $statement = Statement::of($user->id, Period::read($key) ?? abort(404));

        return Sheet::download("sre-statement-{$key}.csv", ['Date', 'Number', 'What', 'For', 'Type, part and invoice', 'Amount', 'Available'], array_map(fn (array $row): array => [CarbonImmutable::parse($row['at'])->setTimezone(Period::ZONE)->toDateString(), $row['number'], $row['title'], $row['words'], implode('; ', $row['why']), $row['cents'] / 100, $row['left'] / 100], $statement->rows));
    }

    /**
     * Every tax year in which something moved, then the months, newest first.
     *
     * @return list<array{key: string, label: string, isOver: bool}>
     */
    private function statements(int $userId): array
    {
        $months = Statement::months($userId);
        $years = [];

        foreach ([Period::month(), ...$months] as $month) {
            $year = Period::year($month->from);
            $years[$year->key] = $year;
        }

        krsort($years);

        return array_map(fn (Period $one): array => ['key' => $one->key, 'label' => $one->label, 'isOver' => $one->isOver()], [...array_values($years), ...array_slice($months, 0, 24)]);
    }
}
