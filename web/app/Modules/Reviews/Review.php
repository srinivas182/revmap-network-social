<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $ask_id
 * @property int $agent_id
 * @property int|null $person_id
 * @property int|null $listing_id
 * @property How $how
 * @property bool $is_invited
 * @property string $name
 * @property string|null $suburb
 * @property int $stars
 * @property list<string> $good
 * @property bool|null $again
 * @property string|null $words
 * @property string $status
 * @property string|null $why
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $reply
 * @property CarbonImmutable|null $replied_at
 * @property bool $reply_waits
 * @property CarbonImmutable|null $changed_at
 * @property CarbonImmutable $created_at
 * @property-read User $agent
 */
final class Review extends Model
{
    /** One press each. They are counted on the page of the agent. */
    public const GOOD = ['fast' => 'Answers fast', 'honest' => 'Honest about the price', 'informed' => 'Kept me informed', 'area' => 'Knows the area', 'easy' => 'Easy to deal with', 'result' => 'Got a good result'];

    protected $guarded = [];

    protected $attributes = ['good' => '[]', 'again' => null, 'words' => null, 'suburb' => null, 'why' => null, 'decided_by' => null, 'decided_at' => null, 'reply' => null, 'replied_at' => null, 'reply_waits' => false, 'changed_at' => null, 'is_invited' => false];

    protected function casts(): array
    {
        return ['how' => How::class, 'is_invited' => 'boolean', 'stars' => 'integer', 'good' => 'array', 'again' => 'boolean', 'reply_waits' => 'boolean', ...array_fill_keys(['decided_at', 'replied_at', 'changed_at', 'created_at'], 'immutable_datetime')];
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->where('status', 'live');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return HasMany<Complaint, $this> */
    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    /** @return array<string, mixed> as everyone may read it */
    public function card(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'how' => $this->how->label(), 'invited' => $this->is_invited, 'suburb' => $this->suburb, 'stars' => $this->stars, 'good' => array_values(array_intersect_key(self::GOOD, array_flip($this->good))), 'words' => $this->words,
            'on' => $this->created_at->setTimezone('Australia/Melbourne')->toDateString(), 'changed' => $this->changed_at?->setTimezone('Australia/Melbourne')->toDateString(),
            'reply' => $this->reply_waits ? null : $this->reply, 'repliedOn' => $this->reply_waits ? null : $this->replied_at?->setTimezone('Australia/Melbourne')->toDateString(),
        ];
    }
}
