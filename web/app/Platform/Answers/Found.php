<?php

declare(strict_types=1);

namespace App\Platform\Answers;

/** What one module knows about a question. With text it is a ready answer; with only facts, AI may write one from them. */
final readonly class Found
{
    /**
     * @param  int  $sure  the surest ready answer wins
     * @param  list<Fact>  $facts
     * @param  list<string>  $points  short lines under the text
     * @param  list<array{title: string, detail: string, action: string, href: string}>  $items  things to open, only for the person who asks
     * @param  list<array<string, mixed>>  $homes  cards that anyone may see
     * @param  list<array{kind: string, label: string, href?: string}>  $steps  link, book, ask or owner. A step opens a form; nothing happens by itself
     * @param  array<string, mixed>  $search  the filters that were used, so the next question can add to them
     */
    public function __construct(
        public ?string $text = null, public int $sure = 0, public array $facts = [], public array $points = [], public array $items = [], public array $homes = [], public array $steps = [], public array $search = [],
    ) {}
}
