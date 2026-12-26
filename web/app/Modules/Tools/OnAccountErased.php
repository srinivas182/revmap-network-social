<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Platform\Events\RecordedEvent;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        foreach (HomeCheck::query()->with('photos')->where('user_id', (int) $event->payload['user_id'])->get() as $check) {
            $check->photos->each(fn (CheckPhoto $photo) => $photo->delete());
            $check->delete();
        }
    }
}
