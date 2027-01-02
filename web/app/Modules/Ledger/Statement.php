<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Account;

/** What a member had, got and gave back in one month or tax year. Made from the ledger each time, so it always agrees with it. */
final readonly class Statement
{
    private const GROUPS = ['ready' => 'Earned', 'first' => 'Earned', 'divided' => 'Earned', 'gift' => 'Earned', 'in' => 'Earned', 'back' => 'Taken back', 'cancelled' => 'Taken back', 'check' => 'Held or released', 'kept' => 'Taken back', 'correction' => 'Corrections', 'paid' => 'You asked for this money', 'out' => 'Moved to your bank', 'returned' => 'Moved to your bank'];

    /**
     * @param  array<string, int>  $sums  Earned, Taken back, … in cents
     * @param  list<array{number: string, at: string, title: string, words: string, why: list<string>, cents: int, left: int}>  $rows
     */
    private function __construct(public Period $period, public int $open, public int $close, public array $sums, public array $rows) {}

    public static function of(int $userId, Period $period): self
    {
        $lines = fn () => Line::query()->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->where(['user_id' => $userId, 'account' => Account::Ready->value]);
        $open = (int) $lines()->where('at', '<', $period->from)->sum('cents');
        $left = $open;
        $sums = array_fill_keys(array_unique(array_values(self::GROUPS)), 0);
        $rows = [];
        $all = $lines()->with('posting')->where('at', '>=', $period->from)->where('at', '<', $period->to)->orderBy('posting_id')->get('ledger_lines.*');
        $why = app(Purposes::class)->reasons($userId, array_values($all->map(fn (Line $one): string => $one->posting->topic)->unique()->all()));

        foreach ($all as $one) {
            $left += $one->cents;
            $sums[self::GROUPS[$one->posting->code] ?? 'Corrections'] += $one->cents;
            $rows[] = ['number' => $one->posting->number(), 'at' => $one->posting->at->toIso8601String(), 'title' => self::title($one->posting->code, $one->cents), 'words' => $one->words ?? $one->posting->words, 'why' => Purposes::words($why[$one->posting->topic] ?? [], $one->cents), 'cents' => $one->cents, 'left' => $left];
        }

        return new self($period, $open, $left, array_filter($sums), $rows);
    }

    public static function title(string $code, int $cents): string
    {
        return match (true) {
            $code === 'back' => $cents < 0 ? 'Taken back, the customer got a refund' : 'Given back, the refund did not go through', $code === 'check' => $cents < 0 ? 'Held while we check' : 'Released', $code === 'gift' => 'A home was sold', $code === 'correction' => 'Correction by SRE', $code === 'paid' => $cents < 0 ? 'Paid to you' : 'A payment came back', $code === 'out' => 'Moved to your bank', $code === 'returned' => 'Came back to your wallet', $code === 'cancelled' => 'Cancelled', $cents > 0 => 'Reward ready', default => 'Taken back',
        };
    }

    /** @return list<Period> months with something in them, the newest first */
    public static function months(int $userId): array
    {
        $first = Line::query()->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->where(['user_id' => $userId, 'account' => Account::Ready->value])->selectRaw("distinct to_char(at at time zone 'Australia/Melbourne', 'YYYY-MM') as month")->orderByDesc('month')->toBase()->pluck('month');

        return array_values(array_filter($first->map(fn (mixed $month): ?Period => Period::read((string) $month))->all()));
    }
}
