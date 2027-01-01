<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

/** How the money of a listing package is divided. HQ can change every number in a new version of the rule. */
final class Split
{
    /** The introducer and five levels before the old admin page was seen. */
    public const OLD_LEVELS = ['introducer' => 700, 'second' => 500, 'third' => 360, 'fourth' => 240, 'fifth' => 140, 'sixth' => 60];

    /** Whoever introduced a customer earns from everything that customer buys, and five levels above too (Wes, 1 January 2027). In the same proportion as for a listing. */
    public const ADVERT = ['sre' => 8000, 'introducer' => 1300, 'second' => 240, 'third' => 160, 'fourth' => 120, 'fifth' => 100, 'sixth' => 80];

    public const ELSE = ['sre' => 9000, 'introducer' => 650, 'second' => 120, 'third' => 80, 'fourth' => 60, 'fifth' => 50, 'sixth' => 40];

    /**
     * The split of Wes, 30 December 2026: of all money that is used, 10% for the introduction, 40% for everyone
     * who did real marketing, 50% for SRE. Each listing fee and each social fee is half of the price, so 20% and 80% of a half.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function terms(): array
    {
        return [
            // 65, 12, 8, 6, 5 and 4% of the introduction part, as in the old admin: the Socialiser and five levels.
            'fee' => ['shares' => ['sre' => 8000, 'introducer' => 1300, 'second' => 240, 'third' => 160, 'fourth' => 120, 'fifth' => 100, 'sixth' => 80], 'release' => 'closed', 'days' => 14, 'check' => 'none'],
            'social' => ['shares' => ['sre' => 2000, 'sharer' => 8000], 'release' => 'closed', 'days' => 14, 'check' => 'over', 'over' => 20_000, 'both' => 'first', 'credit' => 'top', 'points' => Terms::TOP_POINTS, 'top' => Terms::EVERYONE, 'least' => 200, 'fades' => 180, 'empty' => 'hold', 'raise' => 5000],
        ];
    }
}
