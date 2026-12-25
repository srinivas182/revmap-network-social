<?php

declare(strict_types=1);

namespace App\Modules\Groups\Contracts;

/** Which group a home helps, as its public page may say it. */
interface HomeGifts
{
    /** @return array{name: string, slug: string, raised: int|null, cents: int, status: string}|null null when there is nothing true to say; raised is null when the seller shows only the name */
    public function of(int $listingId): ?array;
}
