<?php

declare(strict_types=1);

namespace App\Platform\Launch;

/** A module that can see for itself if it is ready for the launch. */
interface ProvidesGates
{
    /** @return list<Gate> */
    public function gates(): array;
}
