<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Platform\Events\RecordedEvent;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $user = (int) $event->payload['user_id'];
        Workflow::query()->where('user_id', $user)->delete();
        // What a workflow of the agency wrote down about them.
        Run::query()->where('about_id', $user)->delete();
    }
}
