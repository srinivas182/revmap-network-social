<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Platform\Events\DomainEvent;

/** The agent or business says this person bought, or takes that back. */
final readonly class LeadWon implements DomainEvent
{
    public function __construct(public int $leadId, public string $kind, public ?int $subjectId, public bool $isWon = true) {}

    public static function name(): string
    {
        return 'lead.won';
    }

    public function payload(): array
    {
        return ['lead_id' => $this->leadId, 'kind' => $this->kind, 'subject_id' => $this->subjectId, 'won' => $this->isWon];
    }
}
