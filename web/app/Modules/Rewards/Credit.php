<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Sharing\Contracts\Brought;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;

/** Decides who earned the part for people who shared, and says why. */
final class Credit
{
    private const DID = ['opened' => 'opened it', 'asked' => 'asked the agent', 'booked' => 'booked a visit', 'came' => 'came to see it', 'offered' => 'made an offer', 'contract' => 'asked for the contract', 'bought' => 'bought the home'];

    /**
     * @param  list<Brought>  $brought
     * @param  list<int>  $not  people who may not earn from this home
     * @param  CarbonImmutable|null  $at  the day the package ended; older steps count less, for credit = top
     * @return array<int, array{weight: int, why: list<string>, own: bool, people: list<int>, from: array<string, CarbonImmutable>}> member => their part; from: who they brought, and when that person opened the link
     */
    public static function divide(Terms $terms, array $brought, array $not = [], ?CarbonImmutable $at = null): array
    {
        $found = [];

        foreach ($brought as $one) {
            $points = match ($terms->credit) {
                'buyer' => $one->step === 'bought' ? 60 : 0, 'top' => self::steps($terms, $one, $at ?? CarbonImmutable::now()), default => $terms->points[$one->step] * 60,
            };
            $shares = array_values(array_filter($one->shares, fn (array $share): bool => ! in_array($share['user'], $not, true)));

            if ($points === 0 || $shares === []) {
                continue;
            }

            $earn = match ($terms->both) {
                'last' => [$shares[count($shares) - 1]], 'even' => $shares, default => [$shares[0]],
            };

            // Six people can share one buyer and still get the same whole number.
            foreach (Cents::divide($points, array_fill(0, count($earn), 1)) as $place => $weight) {
                $share = $earn[$place];
                $now = $found[$share['user']] ?? ['weight' => 0, 'why' => [], 'own' => false, 'people' => [], 'from' => []];
                $words = "Someone opened “{$share['title']}” on {$share['at']->setTimezone('Australia/Melbourne')->format('j M')}".($one->step === 'opened' ? '' : ' and '.self::DID[$one->step]).'.'
                    .(count($shares) > 1 ? ' '.match ($terms->both) {
                        'first' => count($shares).' people shared with them. This was the first.', 'last' => count($shares).' people shared with them. This was the last.', default => count($shares).' people shared with them, so they get the same.'
                    } : '');
                $found[$share['user']] = ['weight' => $now['weight'] + $weight, 'why' => [...$now['why'], $words], 'own' => $now['own'] || $share['own'] || $one->userId === $share['user'], 'people' => [...$now['people'], ...($one->userId === null ? [] : [$one->userId])], 'from' => [...$now['from'], $one->person => $share['at']]];
            }
        }

        // All of it was long ago, and the home never sold. Then the work counts as it was, because the bonus is always paid out.
        if ($found === [] && $terms->credit === 'top' && $terms->fades > 0) {
            return self::divide(Terms::from([...$terms->toArray(), 'fades' => 0]), $brought, $not, $at);
        }

        $terms->credit === 'top' && $found = self::best($terms, $found);

        return array_map(fn (array $one): array => [...$one, 'why' => count($one['why']) > 6 ? [...array_slice($one['why'], 0, 5), 'And '.(count($one['why']) - 5).' more people.'] : $one['why']], $found);
    }

    /** Every step counts once, and less with each day that passes, in sixtieths of a point. */
    private static function steps(Terms $terms, Brought $one, CarbonImmutable $at): int
    {
        $sum = 0;

        foreach ($one->steps === [] ? [$one->step => $one->at] : $one->steps as $step => $when) {
            $fresh = $terms->fades === 0 ? 1.0 : max(0.0, 1 - max(0, $when->diffInDays($at)) / $terms->fades);
            $sum += (int) round(($terms->points[$step] ?? 0) * 60 * $fresh);
        }

        return $sum;
    }

    /**
     * @param  array<int, array{weight: int, why: list<string>, own: bool, people: list<int>, from: array<string, CarbonImmutable>}>  $found
     * @return array<int, array{weight: int, why: list<string>, own: bool, people: list<int>, from: array<string, CarbonImmutable>}>
     */
    private static function best(Terms $terms, array $found): array
    {
        $all = array_sum(array_column($found, 'weight'));
        $some = array_filter($found, fn (array $one): bool => $all * $terms->least <= $one['weight'] * 10_000);
        $first = fn (array $one): int => array_reduce($one['from'], fn (int $least, CarbonImmutable $at): int => min($least, $at->getTimestamp()), PHP_INT_MAX);
        // The same points: whoever brought somebody first stands higher.
        uksort($some, fn (int $a, int $b): int => [$some[$b]['weight'], $first($some[$a])] <=> [$some[$a]['weight'], $first($some[$b])]);
        $place = 0;

        return array_map(function (array $one) use (&$place): array {
            $place++;

            return [...$one, 'why' => ["Place {$place} of the people who shared this home, with ".(int) round($one['weight'] / 60).' points.', ...$one['why']]];
        }, array_slice($some, 0, $terms->top, true));
    }
}
