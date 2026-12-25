<?php

declare(strict_types=1);

namespace App\Platform\Helper;

use Closure;

/** Something the helper can explain or write when someone asks. */
final readonly class Topic
{
    /** @param Closure(): Made $make only this person's own data; it runs when they press the button */
    public function __construct(public string $key, public string $title, public string $help, public Closure $make) {}
}
