<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use RuntimeException;

/** Stripe answered no. Its own words are for the history, not for the customer. */
final class StripeRefused extends RuntimeException
{
    public function __construct(string $words, public readonly ?string $reason = null, public readonly int $status = 402)
    {
        parent::__construct($words);
    }
}
