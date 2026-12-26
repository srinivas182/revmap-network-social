<?php

declare(strict_types=1);

namespace App\Platform\Moments;

/** For whom a campaign runs: an agency, one agent in it, or someone who works alone. */
final readonly class Owner
{
    /** @param int|null $userId with an agency: only the people of this agent; without: whose book it is */
    public function __construct(public ?int $agencyId, public ?int $userId) {}

    /** Whose people they are. An agency and its agents share one, so nobody gets the same email twice. */
    public function scope(): string
    {
        return $this->agencyId !== null ? "a:{$this->agencyId}" : "u:{$this->userId}";
    }
}
