<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

/** What other modules may know about leads. */
interface LeadFacts
{
    /**
     * @param  list<int>  $adverts
     * @return array<int, array{leads: int, answered: int, won: int, value: int}> advert => numbers; value in whole dollars
     */
    public function ofAdverts(array $adverts): array;

    /**
     * @param  list<int>  $adverts
     * @return array<string, int> Monday of the week => leads
     */
    public function weeks(array $adverts, int $weeks): array;

    /** @return array{name: string, email: string|null, phone: string|null, message: string|null}|null for the CRM that looks after the home, and nobody else */
    public function forCrm(int $leadId): ?array;
}
