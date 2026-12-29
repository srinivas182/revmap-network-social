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
     * @param  list<array{id: int, product: string, subject: int|null, net: int, gross: int, social: int|null}>  $lines  gross: with GST; social: the part for sharing, in hundredths of a percent, or null when the price has no parts
     */
    public function __construct(public int $billId, public string $number, public string $kind, public string $payer, public int $payerId, public ?int $userId, public ?int $agencyId, public int $total, public int $back, public bool $isDisputed, public array $lines, public CarbonImmutable $at) {}
}
