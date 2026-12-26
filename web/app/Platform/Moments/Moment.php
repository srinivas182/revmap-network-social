<?php

declare(strict_types=1);

namespace App\Platform\Moments;

/** One person, on the day when one campaign fits them. */
final readonly class Moment
{
    /**
     * @param  string  $occasion  makes this moment the only one of its kind, such as 2027 for a birthday
     * @param  int|null  $agentId  who signs it
     * @param  array<string, string>  $marks  what stands in the words, such as home or price
     * @param  list<int>  $homes  homes to show
     */
    public function __construct(public string $email, public string $firstName, public string $occasion, public ?int $agentId = null, public ?string $state = null, public array $marks = [], public array $homes = [], public ?string $link = null) {}
}
