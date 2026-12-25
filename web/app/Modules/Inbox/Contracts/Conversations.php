<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

use App\Models\User;

/** Lets the module that takes a question put it in the inbox of both people. */
interface Conversations
{
    /** Starts the conversation of this lead, or adds to it. Null while the inbox is off. */
    public function open(Question $question, bool $isOpening = true): ?int;

    /** The agent writes to the person of this lead. The person hears of it in the way that fits them. */
    public function answer(int $threadId, User $by, string $words): void;

    /** Someone else looks after this lead now. */
    public function hand(int $leadId, int $agentId): void;

    /** The seller, or every seller, of this home stops reading along. */
    public function closeTo(int $homeId, ?int $ownerId = null): void;

    /** @return int|null the conversation of this lead, when there is one */
    public function ofLead(int $leadId): ?int;

    /** One of them blocked the other, so nothing may pass. */
    public function areApart(?int $person, ?int $other): bool;
}
