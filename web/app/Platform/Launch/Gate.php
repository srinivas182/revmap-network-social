<?php

declare(strict_types=1);

namespace App\Platform\Launch;

/** One thing that must be right before the doors open. */
final readonly class Gate
{
    /**
     * @param  string  $who  who can put it right: MCS, Wes, lawyer, accountant or outside
     * @param  bool  $isMust  the doors stay closed without it
     */
    public function __construct(public string $key, public string $label, public bool $isDone, public string $words, public string $who, public ?string $href = null, public bool $isMust = true, public int $order = 50) {}
}
