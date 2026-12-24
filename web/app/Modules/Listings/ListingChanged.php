<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Events\DomainEvent;

/** Something people see changed. Search, alerts and rewards listen to this. */
final readonly class ListingChanged implements DomainEvent
{
    /** @param list<string> $fields */
    public function __construct(public int $listingId, public ?int $agencyId, public string $status, public array $fields) {}

    public static function name(): string
    {
        return 'listing.changed';
    }

    public function payload(): array
    {
        return ['listing_id' => $this->listingId, 'agency_id' => $this->agencyId, 'status' => $this->status, 'fields' => $this->fields];
    }
}
