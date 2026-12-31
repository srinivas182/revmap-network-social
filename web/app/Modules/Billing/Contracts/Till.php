<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Models\User;
use App\Platform\Roles\RoleContext;

/** The only way a module sells something. It says when it was paid with the event "billing.paid". */
interface Till
{
    /** Payments are switched on, and SRE can take money and write a proper invoice. */
    public function isOpen(?User $user = null): bool;

    /**
     * @return list<array{id: int, name: string, summary: string|null, points: list<string>, words: string, rule: array<string, mixed>, from: int|null, various: bool, later: array{cents: int, on: string}|null}> later: a higher price that is planned. What is on sale now, in cents
     */
    public function shelf(string $kind): array;

    /** @return int|null cents, or null when it has no price yet */
    public function price(int $productId, ?int $value = null, ?string $postcode = null): ?int;

    /**
     * Makes the order and gives the address of the page to pay. An order that costs nothing is finished at once.
     *
     * @param  list<Order>  $orders  all of one kind
     * @param  string  $back  where the person returns, a path on this site
     * @param  string|null  $code  a discount code
     * @param  bool  $monthly  put it on the monthly bill, for an agency that SRE allows it
     * @param  bool  $keep  the person said yes to using the same card again, such as for an advert that goes on
     * @param  bool  $settlement  a lender pays now, and the person pays the lender when the home settles
     */
    public function buy(User $user, ?RoleContext $role, array $orders, string $back, ?string $code = null, bool $monthly = false, bool $keep = false, bool $settlement = false): string;

    /**
     * An agent raises the SNB of a home by a sum they choose. It gives the address of the page to pay.
     *
     * @param  int  $cents  what they pay, with GST
     * @param  int  $raise  whole dollars on top of the SNB
     * @param  int|null  $base  the SNB before the first raise
     */
    public function raise(User $user, ?RoleContext $role, int $home, string $address, int $cents, int $raise, ?int $base, string $back): string;

    /**
     * Buys more of the same from the card that paid for one thing before. It says "billing.paid" or "billing.dropped" later.
     *
     * @param  int  $subjectId  what the card paid for the last time
     * @param  list<Order>  $orders
     * @param  int  $most  cents the person was told; nothing is taken when it costs more
     */
    public function again(string $kind, int $subjectId, array $orders, int $most): bool;

    /** Gives all the money back for one thing, such as an advert that SRE refused. */
    public function giveBack(string $kind, int $subjectId, string $reason): void;

    /** The card that paid for this may be used again. */
    public function keepsCard(string $kind, int $subjectId): bool;
}
