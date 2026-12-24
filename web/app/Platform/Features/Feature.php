<?php

declare(strict_types=1);

namespace App\Platform\Features;

/** A switch a module declares in code. The database only holds changes. */
final readonly class Feature
{
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public Audience $default = Audience::Off,
    ) {}
}
