<?php

declare(strict_types=1);

namespace App\Modules\Billing;

/** The listing packages of Social Real Estate, with the rules they have always had. Basic came with Wes on 2 January 2027. */
enum Campaign: string
{
    case ExtendedSale = 'extended_sale';
    case Accelerated = 'accelerated';
    case PhasedRelease = 'phased_release';
    /** Paid once. A small card under all other homes, and a smaller bonus for sharing. To boost it, the home goes up to a normal package first. */
    case Basic = 'basic';
    case ExtendedRent = 'extended_rent';

    /** The package that Basic follows: so many percent less. */
    public const NORMAL = self::ExtendedSale;

    /** How much less, until HQ types another number (Wes, 2 January 2027). */
    public const LESS = 60;

    /** Who earns from Basic: 20% of the list side and 60% of the social side, where a normal package pays out 80% (Wes, 2 January 2027). HQ can change it. */
    public const SPLIT = ['admin' => 8000, 'levels' => [6500, 1200, 800, 600, 500, 400], 'social' => 4000, 'raise' => 5000];

    /** The rest of an Extended Sale or an Extended Rent is due after this many days, or sooner when the home is sold, let or taken off. */
    public const REST_AFTER = 30;

    public function label(): string
    {
        return match ($this) {
            self::ExtendedSale => 'Extended Sale', self::Accelerated => 'Accelerated', self::PhasedRelease => 'Phased Release', self::Basic => 'Basic', self::ExtendedRent => 'Extended Rent',
        };
    }

    public function isRental(): bool
    {
        return $this === self::ExtendedRent;
    }

    /** All of it is paid at the start, and it follows the price of the normal package. */
    public function isPlain(): bool
    {
        return $this === self::Basic;
    }

    /** The rest is charged by the day: most on the first day, less on each day after. */
    public function byDay(): bool
    {
        return $this === self::Accelerated || $this === self::PhasedRelease;
    }

    /** Said in full before anyone pays. */
    public function words(int $first, int $days, bool $endsFree): string
    {
        if ($first === 100) {
            return $this === self::Basic ? 'Paid once. A small card under the other homes, without the logo and the agent.' : 'Paid once.';
        }

        $end = $this === self::ExtendedRent ? 'let' : 'sold';
        $words = ! $this->byDay() ? "{$first}% now. The rest after ".self::REST_AFTER." days, or when the home is {$end}, if sooner." : "{$first}% now. The rest day by day for up to {$days} days, a little less each day. Sell sooner, and you pay only for the days used.";

        return $words.($endsFree ? ' If you take the home off the market, nothing more is charged'.($this->byDay() ? '.' : ", unless it is {$end} later.") : ' If you take the home off the market, the rest is due then.');
    }

    /**
     * What each day costs, in cents. Whole dollars, as before, and the last day takes what is left.
     *
     * @return list<int>
     */
    public static function days(int $rest, int $days): array
    {
        $all = [];
        $left = $rest;

        for ($day = 1; $day <= $days; $day++) {
            $amount = $day === $days ? $left : min($left, (int) round($rest / 100 * ($days + 1 - $day) / ($days * ($days + 1) / 2)) * 100);
            $all[] = $amount;
            $left -= $amount;
        }

        return $all;
    }
}
