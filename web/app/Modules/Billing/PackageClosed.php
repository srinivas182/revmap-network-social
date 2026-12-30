<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Platform\Events\DomainEvent;

/** The package of a home is over for good: it was sold, given up, or its time ran out. A pause is not an end. */
final readonly class PackageClosed implements DomainEvent
{
    public function __construct(public int $listingId, public bool $isSold) {}

    public static function name(): string
    {
        return 'billing.package-closed';
    }

    public function payload(): array
    {
        return ['listing_id' => $this->listingId, 'sold' => $this->isSold];
    }
}
