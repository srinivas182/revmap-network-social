<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Contracts;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** Lets the module that takes a question put it in the inbox of both people. */
interface Conversations
{
    /** Starts the conversation of this lead, or adds to it. Null while the inbox is off. */
    public function open(Question $question, bool $isOpening = true): ?int;

    /** The agent writes to the person of this lead. The person hears of it in the way that fits them. */
    public function answer(int $threadId, User $by, string $words): void;

    /**
     * An answer that a workflow sends in the name of this person. At most one a day in one conversation, and it says that it is automatic.
     *
     * @return bool false when there is nothing to answer, or it was answered already
     */
    public function auto(int $threadId, User $by, string $words): bool;

    /** @return array{first: string, home: string}|null who asks, and about what; null when this person does not answer there */
    public function asker(int $threadId, int $userId): ?array;

    /** Someone else looks after this lead now. */
    public function hand(int $leadId, int $agentId): void;

    /** The seller, or every seller, of this home stops reading along. */
    public function closeTo(int $homeId, ?int $ownerId = null): void;

    /** @return int|null the conversation of this lead, when there is one */
    public function ofLead(int $leadId): ?int;

    /**
     * One member writes to another. The first words start it; until the other one answers, no more can follow.
     *
     * @return int|null the conversation, or null when it may not start
     */
    public function between(User $from, User $to, string $words): ?int;

    /**
     * The chat of a guest and the owner of a holiday home, after the owner confirmed. One for each trip.
     *
     * @param  string  $words  the first message, in the name of the owner
     * @param  CarbonImmutable  $ends  after this it can only be read
     * @return int|null the conversation, or null while the inbox is off
     */
    public function room(int $tripId, string $about, User $guest, User $owner, string $words, CarbonImmutable $ends): ?int;

    /**
     * One of the two writes, with photos, from another page than the chat.
     *
     * @param  list<UploadedFile>  $files
     */
    public function say(int $threadId, User $who, string $words, array $files): void;

    public function endRoom(int $threadId, CarbonImmutable $ends): void;

    /**
     * Conversations that this member already has with these members.
     *
     * @param  list<int>  $others
     * @return array<int, int> member => conversation
     */
    public function with(int $userId, array $others): array;

    /** Conversations with something this person has not read. */
    public function unread(int $userId): int;

    /** Why a first message to this person cannot go, or null when it can. The same rules for chat and mail. */
    public function whyNot(User $from, User $to): ?string;

    /** False after SRE stopped someone from writing to others. */
    public function mayWrite(int $userId): bool;

    /** From now on this person writes to nobody but SRE. */
    public function stop(int $userId): void;

    /** One of them blocked the other, so nothing may pass. */
    public function areApart(?int $person, ?int $other): bool;
}
