<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

/** One thing to do, with the page to open and what to copy there. */
final readonly class Step
{
    /**
     * @param  array{string, string}|null  $open  the words of the button, and an https address at the service
     * @param  list<array{label: string, value: string}>  $copy  ready to paste at the service; a value may have more lines
     */
    public function __construct(public string $words, public ?array $open = null, public array $copy = []) {}
}
