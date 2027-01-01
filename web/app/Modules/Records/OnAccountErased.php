<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\Storage;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        Record::query()->where('user_id', $user = (int) $event->payload['user_id'])->delete();
        Storage::disk('local')->deleteDirectory(Record::folderOf($user));
    }
}
