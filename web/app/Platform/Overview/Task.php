<?php

declare(strict_types=1);

namespace App\Platform\Overview;

final readonly class Task
{
    /** @param int $priority 1 is most urgent */
    public function __construct(
        public string $title,
        public string $detail,
        public string $action,
        public string $href,
        public string $tone = 'plain',
        public int $priority = 5,
    ) {}
}
