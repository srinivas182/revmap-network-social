<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

use Carbon\CarbonImmutable;

/** One person who came to a home through a shared link, and everyone who shared with them. */
final readonly class Brought
{
    /** From least to most. */
    public const STEPS = ['opened', 'asked', 'booked', 'came', 'offered', 'contract', 'bought'];

    /**
     * @param  string  $person  a mark such as lead:12, never a name
     * @param  int|null  $userId  when they have an account
     * @param  value-of<self::STEPS>  $step  how far they came
     * @param  list<array{user: int, title: string, at: CarbonImmutable, own: bool}>  $shares  who shared, the first one first; own: the sharer's own browser
     * @param  array<string, CarbonImmutable>  $steps  every step they took, and when
     */
    public function __construct(public string $person, public ?int $userId, public string $step, public array $shares, public CarbonImmutable $at, public array $steps = []) {}
}
