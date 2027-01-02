<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** One thing to buy. */
final readonly class Order
{
    /**
     * @param  int|null  $subjectId  what it is for, such as the listing or the advert
     * @param  string  $words  what the invoice says
     * @param  int|null  $value  a home's price or weekly rent, in dollars
     * @param  string|null  $postcode  for an advert
     * @param  int  $times  how many of it, such as 3 months
     * @param  int  $off  percent less, such as for many adverts together
     * @param  string|null  $place  a home that is not listed yet, its address written in one way
     * @param  string|null  $back  for such a home: where the owner returns after paying
     * @param  int|null  $cents  a sum that the person chose, only for a raise of an SNB
     * @param  int|null  $raise  for such a raise: whole dollars on top of the SNB
     * @param  int|null  $base  for such a raise: the SNB before the first one
     * @param  int|null  $up  the Basic package that this one takes the place of
     * @param  int  $paid  cents that were paid for that one, and come off
     */
    public function __construct(public int $productId, public ?int $subjectId, public string $words, public ?int $value = null, public ?string $postcode = null, public int $times = 1, public int $off = 0, public ?string $place = null, public ?string $back = null, public ?int $cents = null, public ?int $raise = null, public ?int $base = null, public ?int $up = null, public int $paid = 0) {}
}
