<?php

declare(strict_types=1);

namespace App\Platform\Find;

/** One line that the search of SRE has found. */
final readonly class Found
{
    public function __construct(public string $title, public string $detail, public string $href) {}
}
