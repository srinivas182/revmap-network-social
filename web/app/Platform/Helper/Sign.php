<?php

declare(strict_types=1);

namespace App\Platform\Helper;

/** Something a person should know now. It always shows the numbers it comes from, and the page where they can check it. */
final readonly class Sign
{
    /**
     * @param  string  $key  the same news always has the same key
     * @param  list<array{0: string, 1: string}>  $proof  what it is based on: a label and a number
     * @param  int  $priority  1 is most urgent
     */
    public function __construct(public string $key, public string $title, public string $words, public array $proof, public string $href, public string $action = 'Look', public string $tone = 'plain', public int $priority = 5) {}
}
