<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** What was really paid. The events "billing.received" and "billing.changed" say when to look. */
interface Receipts
{
    public function find(int $billId): ?Receipt;

    /**
     * @param  list<int>  $billIds
     * @return array<int, string> bill => the number on the invoice
     */
    public function numbers(array $billIds): array;

    /**
     * Which payment each line was, in a few words, such as "First payment" or "Difference, as the price went up".
     *
     * @param  list<int>  $lineIds
     * @return array<int, string>
     */
    public function payments(array $lineIds): array;

    /** @return list<Receipt> oldest first */
    public function between(CarbonImmutable $from, CarbonImmutable $to, string $kind, int $most = 500): array;

    /** What came in for this home so far, without GST and refunds, in cents. */
    public function forHome(int $listingId): int;

    /**
     * Homes whose package stands on the monthly bill of an agency, and is not paid yet.
     *
     * @param  list<int>  $listingIds
     * @return array<int, string> listing => the package and the home, in words
     */
    public function notPaidYet(array $listingIds): array;

    /** The first day this customer paid for this kind of thing. */
    public function firstPaid(int $payerId, string $kind): ?CarbonImmutable;
}
