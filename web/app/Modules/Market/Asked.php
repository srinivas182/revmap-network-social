<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Market\Contracts\PriceRange;

/** The one door to a range, so the same rules hold on the site and in a report. */
final readonly class Asked implements PriceRange
{
    public function __construct(private Range $range, private Accuracy $accuracy) {}

    public function ask(array $facts, string $state, array $leftOut = []): array
    {
        $problem = $this->accuracy->problem($state);
        $answer = $problem === null ? $this->range->of($facts, $leftOut) : $problem;

        return ['answer' => is_array($answer) ? $answer : null, 'problem' => is_string($answer) ? $answer : null, 'test' => $this->accuracy->now()[$state] ?? null];
    }
}
