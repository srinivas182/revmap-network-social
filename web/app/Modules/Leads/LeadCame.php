<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Events\DomainEvent;

/** Someone asked about a home, an agent or an advert. Personal details are never in an event. */
final readonly class LeadCame implements DomainEvent
{
    public function __construct(public int $leadId, public string $kind, public ?int $subjectId) {}

    public static function name(): string
    {
        return 'lead.came';
    }

    public function payload(): array
    {
        return ['lead_id' => $this->leadId, 'kind' => $this->kind, 'subject_id' => $this->subjectId];
    }
}
