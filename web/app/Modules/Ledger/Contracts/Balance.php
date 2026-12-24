<?php

declare(strict_types=1);

namespace App\Modules\Ledger\Contracts;

/** How much one account should hold for one thing. */
final readonly class Balance
{
    public function __construct(public Account $account, public int $cents, public ?int $userId = null, public ?string $words = null) {}
}
