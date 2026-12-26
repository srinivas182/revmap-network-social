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

    /** @return list<int> the agencies where this person works now */
    public function of(int $userId): array;

    /** @return array{name: string, abn: string|null}|null what must stand under an email that an agency sends */
    public function business(int $agencyId): ?array;

    /** The person who runs the agency. */
    public function owner(int $agencyId): ?int;

    /**
     * Everyone who can or could hold a home, also those who left, for numbers from the past.
     *
     * @return array<int, array{name: string, office: int|null, here: bool}>
     */
    public function roster(int $agencyId): array;

    /** @return array<int, string> offices, by name */
    public function offices(int $agencyId): array;

    /** @param list<int> $ids
     * @return array<int, string>
     */
    public function names(array $ids): array;

    /** @return array<int, string> approved agencies, by name */
    public function approved(): array;
}
