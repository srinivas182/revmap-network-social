<?php

declare(strict_types=1);

namespace App\Platform\Speed;

/** A module that can time its own work. It only runs on a database of invented homes. */
interface ProvidesSpeed
{
    /** @return list<Measure> */
    public function measure(): array;
}
