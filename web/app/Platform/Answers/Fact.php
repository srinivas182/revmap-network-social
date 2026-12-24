<?php

declare(strict_types=1);

namespace App\Platform\Answers;

/** Something the assistant may use in an answer, and the page where a person can check it. */
final readonly class Fact
{
    public function __construct(public string $title, public string $words, public string $href) {}
}
