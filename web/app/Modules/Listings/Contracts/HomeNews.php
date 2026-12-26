<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/** What happens with homes that people can see: why today is a good day to share one. */
interface HomeNews
{
    /** new, open, price, auction and sold; and let for a rental. */
    public const KINDS = ['new', 'open', 'price', 'auction', 'sold', 'let'];

    /** @return list<array{home: int, kind: string}> the best first within each kind */
    public function today(int $most): array;

    /** @return array<string, string> kind => the words for it, such as "Saturday 10:00 am"; only what is true now */
    public function of(int $listingId): array;

    /** When the price went down in the last days. Null when it did not, or when the price is not shown. */
    public function cheaperSince(int $listingId): ?CarbonImmutable;

    /** @return list<int> homes with their very first open time today */
    public function firstOpen(): array;

    /** @return list<int> homes with an auction today */
    public function auctions(): array;

    /**
     * What each agent did in these days.
     *
     * @return array<int, array{listed: int, sold: int, let: int}> agent => numbers
     */
    public function agents(CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return list<int> homes this agent sold or let in these days, the last one first */
    public function done(int $agentId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return list<int> homes of this seller that were sold in these days */
    public function soldBy(int $sellerId, CarbonImmutable $from, CarbonImmutable $to): array;

    /** @return array{agent: int|null, isRental: bool, publishedAt: CarbonImmutable|null}|null the person who looks after a home */
    public function who(int $listingId): ?array;
}
