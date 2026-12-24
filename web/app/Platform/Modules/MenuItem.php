<?php

declare(strict_types=1);

namespace App\Platform\Modules;

final readonly class MenuItem
{
    public function __construct(
        public string $label,
        public string $href,
        public string $icon,
        public int $order = 50,
    ) {}
}
