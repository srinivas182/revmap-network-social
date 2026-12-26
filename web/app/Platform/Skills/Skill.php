<?php

declare(strict_types=1);

namespace App\Platform\Skills;

/** One thing the assistant can look up or do for someone, in the words that the AI reads to choose it. */
final readonly class Skill
{
    /**
     * @param  string  $key  such as tasks.add
     * @param  string  $about  what it does, with one example of what people say
     * @param  array<string, string>  $fields  name => what it holds
     * @param  bool  $changes  it changes something, so the person sees it first and presses a button
     */
    public function __construct(public string $key, public string $about, public array $fields = [], public bool $changes = true) {}
}
