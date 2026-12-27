<?php

declare(strict_types=1);

namespace App\Modules\Social;

use RuntimeException;

/** The place did not take it. The message is for the person who pressed the button. */
final class Refused extends RuntimeException
{
    /** @param bool $isOver the connection does not work any more */
    public function __construct(string $words, public readonly bool $isOver = false)
    {
        parent::__construct($words);
    }
}
