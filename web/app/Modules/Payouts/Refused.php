<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use RuntimeException;

/** The other side understood us and said no. Trying the same again does not help. */
final class Refused extends RuntimeException
{
    public function __construct(string $message, public readonly string $why = '')
    {
        parent::__construct($message);
    }
}
