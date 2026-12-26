<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One person dealt with one agent, so they may write a review.
 *
 * @property int $id
 * @property string $token
 * @property int $agent_id
 * @property int|null $person_id
 * @property string|null $email
 * @property string|null $name
 * @property int|null $listing_id
 * @property How $how
 * @property int|null $invited_by
 * @property CarbonImmutable|null $send_on
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $stopped_at
 * @property CarbonImmutable $happened_at
 * @property-read User $agent
 * @property-read User|null $person
 * @property-read Review|null $review
 */
final class Ask extends Model
{
    protected $table = 'review_asks';

    protected $guarded = [];

    protected $attributes = ['person_id' => null, 'email' => null, 'name' => null, 'listing_id' => null, 'invited_by' => null, 'send_on' => null, 'sent_at' => null, 'reminded_at' => null, 'stopped_at' => null];

    protected function casts(): array
    {
        return ['how' => How::class, 'send_on' => 'immutable_date', ...array_fill_keys(['sent_at', 'reminded_at', 'stopped_at', 'happened_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function who(): string
    {
        return $this->person->name ?? $this->name ?? '';
    }
}
