<?php

declare(strict_types=1);

namespace App\Platform\Reports;

/** Two places that must say the same. */
final readonly class Check
{
    public function __construct(public string $label, public bool $isRight, public string $words, public ?string $href = null) {}
}
