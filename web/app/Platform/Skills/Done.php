<?php

declare(strict_types=1);

namespace App\Platform\Skills;

/** What the assistant says after it did something, and where to see it. */
final readonly class Done
{
    public function __construct(public string $text, public ?string $label = null, public ?string $href = null) {}
}
