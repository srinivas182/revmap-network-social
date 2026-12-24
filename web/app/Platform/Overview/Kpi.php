<?php

declare(strict_types=1);

namespace App\Platform\Overview;

/** One number for the Admin dashboard. Tone is good, warn, bad or plain. */
final readonly class Kpi
{
    /** @param list<int|float> $trend oldest first */
    public function __construct(
        public string $label,
        public string $value,
        public string $note,
        public string $tone = 'plain',
        public ?string $href = null,
        public array $trend = [],
        public int $order = 50,
    ) {}
}
