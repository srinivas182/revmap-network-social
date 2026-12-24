<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Models\User;

interface ListingIntake
{
    /** @return array{result: string, id: int|null} result is new, changed, same, older, unknown, or twin when another CRM link already looks after this home */
    public function receive(IncomingListing $incoming): array;

    /**
     * Puts a person's answer on homes that already came from a CRM.
     *
     * @param  list<string>  $externalIds
     * @param  array<string, mixed>  $fields
     * @param  string|null  $note  the note this answer ends
     * @param  string|null  $source  which CRM link the homes came by
     */
    public function correct(int $agencyId, array $externalIds, array $fields, ?string $note, User $by, ?string $source = null): int;
}
