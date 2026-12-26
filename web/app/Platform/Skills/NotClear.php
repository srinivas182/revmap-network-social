<?php

declare(strict_types=1);

namespace App\Platform\Skills;

use RuntimeException;

/** Something is missing, or there is no such thing. The message is what the assistant says. */
final class NotClear extends RuntimeException
{
    /** @param string|null $field what the next words of the person fill in, when the message asks for it */
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
