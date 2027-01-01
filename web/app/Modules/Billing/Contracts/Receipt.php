<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** Money that came in on one bill, without GST, in cents. */
final readonly class Receipt
{
    /**
     * @param  int|null  $userId  the person who bought it
     * @param  int  $total  what was paid, without GST
     * @param  int  $back  how much of that was given back
     * @param  bool  $isDisputed  a bank asks for this money back
     * @param  list<array{id: int, fee?: int, product: string, subject: int|null, net: int, gross: int, social: int|null, rest: int, back: int, split?: array{admin: int, levels: list<int>, social: int, raise: int, payout?: int}|null}>  $lines  split: the percentages of this package, or null for the usual rules; gross: with GST; social: the part for sharing, in hundredths of a percent, or null when the price has no parts; rest: the part of net that goes back when days are not used; back: what went back for this line alone, a part of the whole back
     */
    public function __construct(public int $billId, public string $number, public string $kind, public string $payer, public int $payerId, public ?int $userId, public ?int $agencyId, public int $total, public int $back, public bool $isDisputed, public array $lines, public CarbonImmutable $at) {}
}
