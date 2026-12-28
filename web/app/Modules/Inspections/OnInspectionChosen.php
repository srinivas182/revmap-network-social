<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Events\RecordedEvent;
use Carbon\CarbonImmutable;

/** The agent agreed a day with somebody on their board, so it is a visit now. */
final readonly class OnInspectionChosen
{
    public function __construct(private Visits $visits, private OpenTimes $times, private VisitLeads $leads) {}

    public function handle(RecordedEvent $event): void
    {
        $home = $this->times->home((int) $event->payload['home_id']);
        $who = $this->leads->who((int) $event->payload['lead_id']);
        $home === null || $who === null || $this->visits->agree($home, CarbonImmutable::parse((string) $event->payload['at']), $who, (int) $event->payload['lead_id']);
    }
}
