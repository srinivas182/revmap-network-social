<?php

declare(strict_types=1);

namespace App\Platform\Skills;

/** What will happen, in words that a person can check. Nothing has happened yet. */
final readonly class Plan
{
    /**
     * @param  string  $title  such as "Move Ben Brown to Won"
     * @param  array<string, string>  $lines  label => value
     * @param  array<string, mixed>  $exact  what do() needs, with numbers of records, not names
     * @param  string  $button  on the button that does it
     */
    public function __construct(public string $title, public array $lines, public array $exact, public string $button = 'Do it') {}
}
