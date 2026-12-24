<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Events\RecordedEvent;

/** An agent keeps a question that someone sent them, for as long as SRE keeps leads. The link to an account goes. */
final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        Lead::query()->where('person_id', (int) $event->payload['user_id'])->toBase()->update(['person_id' => null]);
    }
}
