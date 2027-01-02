<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Ledger\Contracts\Reason;
use Illuminate\Support\Facades\DB;

/**
 * What money in a wallet was for. A member moves any amount to the bank, so a payment has no invoice of its own.
 * What came first leaves first: each payment takes the oldest money that is still there, and that says what it pays.
 */
final class Purposes
{
    /**
     * @param  list<string>  $topics
     * @return array<string, list<Reason>>
     */
    public function reasons(int $userId, array $topics): array
    {
        $all = [];

        foreach (app()->tagged(Explains::class) as $one) {
            assert($one instanceof Explains);

            $all += $topics === [] ? [] : $one->reasons($userId, $topics);
        }

        return $all;
    }

    /**
     * @param  list<Reason>  $reasons
     * @param  int  $cents  what moved now, which can be one half of the whole part
     * @return list<string>
     */
    public static function words(array $reasons, int $cents): array
    {
        $all = array_sum(array_map(fn (Reason $one): int => $one->cents, $reasons));
        $words = array_map(fn (Reason $one): string => $one->words(), $reasons);

        return $words === [] || $all <= abs($cents) ? $words : [...$words, 'A part of $'.number_format($all / 100, 2)];
    }

    /**
     * @param  list<string>  $payments  topics of payments to the bank
     * @return array<string, list<array{cents: int, words: string, why: list<string>}>>
     */
    public function of(int $userId, array $payments): array
    {
        $left = [];
        $about = [];
        $taken = [];

        foreach (DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->where(['user_id' => $userId, 'account' => Account::Ready->value])->orderBy('posting_id')->orderBy('ledger_lines.id')->get(['topic', 'cents', 'ledger_lines.words as line', 'ledger_postings.words as posting']) as $line) {
            $topic = (string) $line->topic;
            $cents = (int) $line->cents;

            if (str_starts_with($topic, 'payout:')) {
                // It came back: everything it took is there again.
                foreach ($cents > 0 ? ($taken[$topic] ?? []) : [] as $from => $sum) {
                    $left[$from] += $sum;
                }

                $taken[$topic] = $cents > 0 ? [] : self::take($left, -$cents);
            } elseif ($cents > 0) {
                $left[$topic] = ($left[$topic] ?? 0) + $cents;
                $about[$topic] = (string) ($line->line ?? $line->posting);
            } else {
                // A refund takes from its own money first. What was paid out already is missing from the rest.
                $own = min(-$cents, $left[$topic] ?? 0);
                $left[$topic] = ($left[$topic] ?? 0) - $own;
                self::take($left, -$cents - $own);
            }
        }

        $taken = array_intersect_key($taken, array_flip($payments));
        $why = $this->reasons($userId, array_values(array_unique(array_merge(...array_values(array_map(array_keys(...), $taken))))));

        return array_map(fn (array $parts): array => array_map(fn (string $topic, int $cents): array => ['cents' => $cents, 'words' => $about[$topic], 'why' => self::words($why[$topic] ?? [], $cents)], array_keys($parts), array_values($parts)), $taken);
    }

    /**
     * @param  array<string, int>  $left
     * @return array<string, int>
     */
    private static function take(array &$left, int $cents): array
    {
        $taken = [];

        foreach ($left as $topic => $sum) {
            $part = min($cents, $sum);

            if ($part > 0) {
                $left[$topic] -= $part;
                $taken[$topic] = $part;
                $cents -= $part;
            }
        }

        return $taken;
    }
}
