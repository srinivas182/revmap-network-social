<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Events\RecordedEvent;

/** Their name leaves the wall and their pictures go. What they told us stays, without who it was. */
final readonly class OnAccountErased
{
    public function __construct(private Pictures $pictures) {}

    public function handle(RecordedEvent $event): void
    {
        $id = (int) $event->payload['user_id'];
        Thanks::query()->where('user_id', $id)->delete();

        foreach (Idea::query()->where('user_id', $id)->get() as $idea) {
            $this->pictures->drop($idea);
            $idea->update(['user_id' => null, 'agency_id' => null, 'picture' => null, 'device' => null]);
        }
    }
}
