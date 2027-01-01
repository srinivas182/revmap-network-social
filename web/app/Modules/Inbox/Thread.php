<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * @property int $id
 * @property string $kind
 * @property string $about
 * @property string $topic
 * @property int|null $subject_id
 * @property int|null $lead_id
 * @property int|null $agency_id
 * @property string $name
 * @property string|null $guest_email
 * @property CarbonImmutable|null $guest_due_at
 * @property int $guest_sent_to
 * @property int|null $staff_id
 * @property CarbonImmutable|null $waits_since
 * @property CarbonImmutable|null $due_at
 * @property int|null $first_answer
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $closed_at
 * @property bool $is_blocked
 * @property bool|null $helped
 * @property int $last_id
 * @property string|null $last_side
 * @property string|null $last_words
 * @property CarbonImmutable $last_at
 * @property CarbonImmutable $created_at
 */
final class Thread extends Model
{
    /** The topic of a conversation between two members, not about a home or a question. */
    public const PERSON = 'person';

    /** A guest and the owner of a holiday home, after the booking. */
    public const STAY = 'stay';

    protected $guarded = [];

    protected $attributes = ['subject_id' => null, 'lead_id' => null, 'agency_id' => null, 'guest_email' => null, 'guest_due_at' => null, 'guest_sent_to' => 0, 'staff_id' => null, 'waits_since' => null, 'due_at' => null, 'first_answer' => null, 'ends_at' => null, 'closed_at' => null, 'is_blocked' => false, 'helped' => null, 'last_id' => 0, 'last_side' => null, 'last_words' => null];

    protected function casts(): array
    {
        return ['is_blocked' => 'boolean', 'helped' => 'boolean', ...array_fill_keys(['guest_due_at', 'waits_since', 'due_at', 'ends_at', 'closed_at', 'last_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isSupport(): bool
    {
        return $this->kind === 'support';
    }

    /** Somebody asks about a home, an agent or an advert. */
    public function isEnquiry(): bool
    {
        return $this->kind === 'chat' && ! $this->isPersonal();
    }

    public function isPersonal(): bool
    {
        return in_array($this->topic, [self::PERSON, self::STAY], true);
    }

    /** It can be read, and nobody can write any more. */
    public function hasEnded(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    /** Someone who writes to a member they do not know yet gets one message, until there is an answer. */
    public function waitsForAnswer(Side $side): bool
    {
        return $this->topic === self::PERSON && $side === Side::Asker && $this->last_id > 0 && $this->messages()->where('side', Side::Agent->value)->doesntExist();
    }

    /** @return array<int, array{side: string, read: int}> */
    public function people(): array
    {
        return DB::table('thread_people')->where('thread_id', $this->id)->get()->mapWithKeys(fn (stdClass $one): array => [(int) $one->user_id => ['side' => (string) $one->side, 'read' => (int) $one->read_to]])->all();
    }

    public function join(int $user, Side $side): void
    {
        DB::table('thread_people')->insertOrIgnore(['thread_id' => $this->id, 'user_id' => $user, 'side' => $side->value, 'read_to' => 0]);
    }

    /** A private page for someone without an account. Whoever has the email has the link, and nobody can guess it. */
    public function guestLink(): string
    {
        return url("/talk/{$this->id}/{$this->guestKey()}");
    }

    public function guestKey(): string
    {
        return substr(hash_hmac('sha256', "talk.{$this->id}.{$this->guest_email}", (string) config('app.key')), 0, 32);
    }
}
