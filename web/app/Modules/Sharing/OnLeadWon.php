<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

/** The agent said who bought the home, or that it was somebody else after all. */
final class OnLeadWon
{
    public function __construct(private readonly ShareTrail $trail) {}

    public function handle(RecordedEvent $event): void
    {
        [$home, $person] = [(int) $event->payload['subject_id'], "lead:{$event->payload['lead_id']}"];

        if ($event->payload['kind'] === 'home') {
            $event->payload['won'] ? $this->trail->follow($home, 'bought', $person) : DB::table('share_steps')->where(['listing_id' => $home, 'person' => $person, 'step' => 'bought'])->delete();
        }
    }
}
