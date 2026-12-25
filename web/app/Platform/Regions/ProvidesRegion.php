<?php

declare(strict_types=1);

namespace App\Platform\Regions;

/** A module that knows something about a region that is about to open. */
interface ProvidesRegion
{
    /** @return list<Step> */
    public function steps(Area $area): array;

    /**
     * How far each agency is, by its number: the day it did what this module looks at.
     *
     * @param  list<int>|null  $agencies  null asks which agencies belong to the area
     * @return array<int, string>
     */
    public function agencies(Area $area, ?array $agencies): array;

    /** The heading above those days, or null when the module has none. */
    public function heading(): ?string;
}
