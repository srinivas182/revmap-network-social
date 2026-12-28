<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

/** Somebody whom a member knows becomes a lead of one agent. */
interface ReferredLeads
{
    /** @return int the lead */
    public function take(int $referralId, int $agentId, ?int $agencyId, string $about, string $name, ?string $email, ?string $phone, ?string $words, string $agreed): int;
}
