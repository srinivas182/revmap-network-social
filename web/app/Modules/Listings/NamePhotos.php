<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Names the rooms on the photos that an agent just sent. Once for the whole lot, and again only for new ones. */
final class NamePhotos implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $listingId)
    {
        $this->onQueue('photos');
    }

    public function uniqueId(): string
    {
        return (string) $this->listingId;
    }

    public function handle(PhotoRooms $rooms): void
    {
        $listing = Listing::query()->find($this->listingId);
        $listing === null || $listing->isFinished() || $rooms->name($listing);
    }
}
