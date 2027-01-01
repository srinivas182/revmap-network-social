<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\Storage;

/** The rows went with the card. Now the photos and receipts go too. */
final class OnCardDropped
{
    public function handle(RecordedEvent $event): void
    {
        Storage::disk('local')->deleteDirectory(Record::folderOf((int) $event->payload['user_id']).'/'.(int) $event->payload['card_id']);
    }
}
