<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

interface AgencyDirectory
{
    /** Finds the agent a CRM names, by email, inside one agency only. */
    public function agentByEmail(int $agencyId, string $email): ?int;

    /** @param list<int> $ids
     * @return array<int, string>
     */
    public function names(array $ids): array;

    /** @return array<int, string> approved agencies, by name */
    public function approved(): array;
}
