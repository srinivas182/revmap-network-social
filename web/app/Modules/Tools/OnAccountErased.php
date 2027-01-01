<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Platform\Events\RecordedEvent;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        SeenHome::query()->where('user_id', $user = (int) $event->payload['user_id'])->get()->each(fn (SeenHome $one) => $one->remove());
        HomeCheck::query()->with('photos')->where('user_id', $user)->get()->each(fn (HomeCheck $one) => $one->remove());
    }
}
