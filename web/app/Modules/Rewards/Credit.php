<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Sharing\Contracts\Brought;
use App\Platform\Support\Cents;

/** Decides who earned the part for people who shared, and says why. */
final class Credit
{
    private const DID = ['opened' => 'opened it', 'asked' => 'asked the agent', 'booked' => 'booked a visit', 'came' => 'came to see it', 'bought' => 'bought the home'];

    /**
     * @param  list<Brought>  $brought
     * @param  list<int>  $not  people who may not earn from this home
     * @return array<int, array{weight: int, why: list<string>, own: bool, people: list<int>}> member => their part
     */
    public static function divide(Terms $terms, array $brought, array $not = []): array
    {
        $found = [];

        foreach ($brought as $one) {
            $points = $terms->credit === 'buyer' ? ($one->step === 'bought' ? 1 : 0) : $terms->points[$one->step];
            $shares = array_values(array_filter($one->shares, fn (array $share): bool => ! in_array($share['user'], $not, true)));

            if ($points === 0 || $shares === []) {
                continue;
            }

            $earn = match ($terms->both) {
                'last' => [$shares[count($shares) - 1]], 'even' => $shares, default => [$shares[0]],
            };

            // Six people can share one buyer and still get the same whole number.
            foreach (Cents::divide($points * 60, array_fill(0, count($earn), 1)) as $at => $weight) {
                $share = $earn[$at];
                $now = $found[$share['user']] ?? ['weight' => 0, 'why' => [], 'own' => false, 'people' => []];
                $words = "Someone opened “{$share['title']}” on {$share['at']->setTimezone('Australia/Melbourne')->format('j M')}".($one->step === 'opened' ? '' : ' and '.self::DID[$one->step]).'.'
                    .(count($shares) > 1 ? ' '.match ($terms->both) {
                        'first' => count($shares).' people shared with them. This was the first.', 'last' => count($shares).' people shared with them. This was the last.', default => count($shares).' people shared with them, so they get the same.'
                    } : '');
                $found[$share['user']] = ['weight' => $now['weight'] + $weight, 'why' => [...$now['why'], $words], 'own' => $now['own'] || $share['own'] || $one->userId === $share['user'], 'people' => [...$now['people'], ...($one->userId === null ? [] : [$one->userId])]];
            }
        }

        return array_map(fn (array $one): array => [...$one, 'why' => count($one['why']) > 6 ? [...array_slice($one['why'], 0, 5), 'And '.(count($one['why']) - 5).' more people.'] : $one['why']], $found);
    }
}
