<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Events\DomainEvent;

/** Somebody threw away the folder of one home, with its papers. */
final readonly class FolderDropped implements DomainEvent
{
    public function __construct(public int $userId, public int $listingId) {}

    public static function name(): string
    {
        return 'folder.dropped';
    }

    public function payload(): array
    {
        return ['user_id' => $this->userId, 'listing_id' => $this->listingId];
    }
}
