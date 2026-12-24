<?php

declare(strict_types=1);

namespace App\Platform\Overview;

/** A module can add its own numbers and jobs to the Admin dashboard. */
interface ProvidesOverview
{
    /** @return list<Kpi> */
    public function kpis(): array;

    /** @return list<Task> things a person should do now */
    public function tasks(): array;
}
