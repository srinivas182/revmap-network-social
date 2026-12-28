<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

/** What someone does around a visit belongs on the lead board of the agent who runs it. */
interface VisitLeads
{
    /**
     * Finds or makes the lead of this person for this home, and writes down what happened. Null while leads are off.
     *
     * @param  array{name: string, email: string|null, phone: string|null}  $person
     * @param  string  $kind  booked, visited, feedback, cancelled or email
     * @param  list<string>  $wants  visit, price or contract
     * @param  bool  $needsAnswer  someone must call or write back
     */
    public function note(int $homeId, array $person, ?int $userId, string $kind, ?string $words, string $agreed, array $wants = [], bool $needsAnswer = false, ?int $by = null): ?int;

    /** @return array{name: string, email: string|null, phone: string|null, person: int|null, agreed: string}|null who the lead is, while we still have it */
    public function who(int $leadId): ?array;
}
