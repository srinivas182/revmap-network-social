<?php

declare(strict_types=1);

namespace App\Platform\Moments;

/** For whom a campaign runs: an agency, one agent in it, someone who works alone, the account of a community group, or SRE itself. */
final readonly class Owner
{
    /** @param int|null $userId with an agency: only the people of this agent; without: whose people they are; without both it is SRE */
    public function __construct(public ?int $agencyId, public ?int $userId) {}

    public function isSre(): bool
    {
        return $this->agencyId === null && $this->userId === null;
    }

    /** Whose people they are. An agency and its agents share one, so nobody gets the same email twice. */
    public function scope(): string
    {
        return $this->agencyId !== null ? "a:{$this->agencyId}" : ($this->userId === null ? 'sre' : "u:{$this->userId}");
    }
}
