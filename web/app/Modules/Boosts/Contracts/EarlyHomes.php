<?php

declare(strict_types=1);

namespace App\Modules\Boosts\Contracts;

/** What the page of a home may say about Early Access. */
interface EarlyHomes
{
    /** @return array{suburb: string, opens: string, slug: string}|null when the home is in Early Access and members may see it */
    public function closed(int $listingId): ?array;

    /** @return string|null when it opens for everyone */
    public function opens(int $listingId): ?string;
}
