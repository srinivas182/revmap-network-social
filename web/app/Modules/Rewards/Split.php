<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

/** How the money of a listing package is divided. HQ can change every number in a new version of the rule. */
final class Split
{
    /**
     * The split of Wes, 30 December 2026: of all money that is used, 10% for the introduction, 40% for the best five
     * who shared, 50% for SRE. Each listing fee and each social fee is half of the price, so 20% and 80% of a half.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function terms(): array
    {
        return [
            // 35, 25, 18, 12, 7 and 3% of the introduction part: the Socialiser and five levels.
            'fee' => ['shares' => ['sre' => 8000, 'introducer' => 700, 'second' => 500, 'third' => 360, 'fourth' => 240, 'fifth' => 140, 'sixth' => 60], 'release' => 'closed', 'days' => 14, 'check' => 'none'],
            'social' => ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'closed', 'days' => 14, 'check' => 'over', 'over' => 20_000, 'both' => 'first', 'credit' => 'top', 'points' => Terms::TOP_POINTS, 'top' => 5, 'least' => 200, 'fades' => 180, 'empty' => 'hold'],
        ];
    }
}
