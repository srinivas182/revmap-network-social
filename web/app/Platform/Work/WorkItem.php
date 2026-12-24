<?php

declare(strict_types=1);

namespace App\Platform\Work;

use App\Platform\Roles\StaffArea;
use Carbon\CarbonImmutable;

/** One thing that waits for a decision by a person at SRE. */
final readonly class WorkItem
{
    /**
     * @param  string  $key  the same thing always has the same key, such as check.12
     * @param  int  $hours  how long it may wait
     * @param  int|null  $not  someone who may not decide it, such as the person who asked
     */
    public function __construct(public string $key, public StaffArea $area, public string $kind, public string $title, public string $detail, public string $href, public CarbonImmutable $since, public int $hours, public ?int $not = null) {}
}
