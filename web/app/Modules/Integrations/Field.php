<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

final readonly class Field
{
    /** @param list<string> $options */
    public function __construct(
        public string $key,
        public string $label,
        public string $help = '',
        public bool $secret = true,
        public ?string $pattern = null,
        public array $options = [],
        /** Stands in the box until someone saves another value. */
        public string $suggested = '',
        public int $max = 500,
    ) {}
}
