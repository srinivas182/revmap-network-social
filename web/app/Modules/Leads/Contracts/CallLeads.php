<?php

declare(strict_types=1);

namespace App\Modules\Leads\Contracts;

use App\Models\User;
use Carbon\CarbonImmutable;

/** A call that someone booked is a lead of the person who makes the call, and of nobody else. */
interface CallLeads
{
    /**
     * @param  string  $kind  home or agent
     * @return array{to: string, agreement: string, agent: int, agency: int|null, about: string}|null null when nobody can take the call
     */
    public function to(string $kind, int $id): ?array;

    /**
     * @param  array{name: string, email: string|null, phone: string}  $person
     * @param  string  $about  what the call is about, for the board
     * @param  string  $words  the first message of the lead
     * @return int|null null when one of the two blocked the other
     */
    public function take(string $kind, int $id, array $person, ?User $user, string $about, string $words, CarbonImmutable $at): ?int;

    /** The time is off. The lead stays, because the person may still want help. */
    public function off(int $leadId, string $words): void;

    /**
     * @param  list<int>  $leads
     * @return array<int, string> lead => open, won or lost
     */
    public function ends(array $leads): array;
}
