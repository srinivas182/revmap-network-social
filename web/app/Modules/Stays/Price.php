<?php

declare(strict_types=1);

namespace App\Modules\Stays;

/** What a stay costs, with every fee that a guest must pay. By law the price we show is the whole price. */
final class Price
{
    /** The price for these nights, or null when the owner wants to be asked, or has no price for so few nights. */
    public static function nights(Stay $stay, int $nights): ?int
    {
        $prices = $stay->prices;
        ksort($prices);

        if ($nights < 1 || $prices === [] || ($stay->asks_longer && $nights > 7)) {
            return null;
        }

        if (isset($prices[$nights])) {
            return (int) $prices[$nights];
        }

        // No price for just so many nights: each night costs as much as in the longest shorter stay that has one.
        $under = array_filter($prices, fn (int $price, int|string $one): bool => (int) $one < $nights, ARRAY_FILTER_USE_BOTH);
        $longest = array_key_last($under);

        return $longest === null ? null : (int) round($under[$longest] / (int) $longest * $nights);
    }

    /** @return array{nights: int, cleaning: int, total: int, now: int|null, off: int}|null now is what the guest pays to book, off is what is saved by paying all at once */
    public static function whole(Stay $stay, int $nights): ?array
    {
        $price = self::nights($stay, $nights);

        if ($price === null) {
            return null;
        }

        $total = $price + (int) $stay->cleaning;
        $off = $stay->pays === 'now' && $stay->now_off !== null ? (int) round($price * $stay->now_off / 100) : 0;

        return ['nights' => $price, 'cleaning' => (int) $stay->cleaning, 'total' => $total - $off, 'now' => $stay->pays === 'part' && $stay->part !== null ? (int) ceil($total * $stay->part / 100) : null, 'off' => $off];
    }

    /** The lowest price for one night, for a card without dates. */
    public static function from(Stay $stay): ?int
    {
        $each = [];

        foreach ($stay->prices as $nights => $price) {
            $each[] = (int) round($price / (int) $nights);
        }

        return $each === [] ? null : min($each);
    }
}
