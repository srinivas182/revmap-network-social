<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

final readonly class Question
{
    /** @param string $topic home, agent or advert */
    public function __construct(public int $leadId, public string $topic, public ?int $subjectId, public string $about, public ?int $agencyId, public ?int $agentId, public ?int $personId, public string $name, public ?string $email, public ?string $words) {}
}
