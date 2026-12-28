<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Events\DomainEvent;

/** An agent gave a lead a day to see the home. Inspections makes the visit. */
final readonly class InspectionChosen implements DomainEvent
{
    public function __construct(public int $leadId, public int $homeId, public string $at) {}

    public static function name(): string
    {
        return 'lead.inspection';
    }

    public function payload(): array
    {
        return ['lead_id' => $this->leadId, 'home_id' => $this->homeId, 'at' => $this->at];
    }
}
