<?php

declare(strict_types=1);

namespace App\Platform\Reports;

/** One line in a report for SRE: a number for each month, and where it comes from. */
final readonly class Figure
{
    /**
     * @param  array<string, int>  $months  month such as 2027-01 => number, or cents
     * @param  string  $sum  add: the months together; last: the newest one counts, such as a balance; middle: the average of the months with something
     * @param  string|null  $href  the page with the records; only people who may open it read this line
     */
    public function __construct(public string $group, public string $label, public array $months, public string $from, public string $unit = 'count', public string $sum = 'add', public ?string $href = null, public bool $isTotal = false) {}
}
