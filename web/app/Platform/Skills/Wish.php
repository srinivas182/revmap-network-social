<?php

declare(strict_types=1);

namespace App\Platform\Skills;

/** What someone asked for: one skill, and what they said about it. */
final readonly class Wish
{
    /** @param array<string, string> $said */
    public function __construct(public string $skill, public array $said = []) {}
}
