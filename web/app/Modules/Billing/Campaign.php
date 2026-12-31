<?php

declare(strict_types=1);

namespace App\Modules\Billing;

/** The four listing packages of Social Real Estate, with the rules they have always had. */
enum Campaign: string
{
    case ExtendedSale = 'extended_sale';
    case Accelerated = 'accelerated';
    case PhasedRelease = 'phased_release';
    case ExtendedRent = 'extended_rent';

    /** The rest of an Extended Sale or an Extended Rent is due after this many days, or sooner when the home is sold, let or taken off. */
    public const REST_AFTER = 30;

    public function label(): string
    {
        return match ($this) {
            self::ExtendedSale => 'Extended Sale', self::Accelerated => 'Accelerated', self::PhasedRelease => 'Phased Release', self::ExtendedRent => 'Extended Rent',
        };
    }

    public function isRental(): bool
    {
        return $this === self::ExtendedRent;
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
            return 'Paid once.';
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
