<?php

declare(strict_types=1);

namespace App\Platform\Work;

/** A module puts what waits for SRE in the one queue. */
interface ProvidesWork
{
    /** @return list<WorkItem> */
    public function waiting(): array;
}
