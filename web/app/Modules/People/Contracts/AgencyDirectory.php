<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

interface AgencyDirectory
{
    /** Finds the agent a CRM names, by email, inside one agency only. */
    public function agentByEmail(int $agencyId, string $email): ?int;

    /** @return array<int, string> active people who can hold a listing, by name */
    public function team(int $agencyId): array;

    /** @return array<int, string> every active person in the agency, by name */
    public function everyone(int $agencyId): array;

    /** The person who runs the agency. */
    public function owner(int $agencyId): ?int;

    /** @param list<int> $ids
     * @return array<int, string>
     */
    public function names(array $ids): array;

    /** @return array<int, string> approved agencies, by name */
    public function approved(): array;
}
