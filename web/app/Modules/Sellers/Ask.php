<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One seller asks one agent. The seller may compare a few, and chooses one.
 *
 * @property int $id
 * @property int $card_id
 * @property int $user_id
 * @property int $agent_id
 * @property int|null $agency_id
 * @property string $status
 * @property array{name: string, email: string, phone: string|null} $contact
 * @property string $agreed
 * @property string|null $message
 * @property float|null $percent of the price, or of the rent for looking after a rental
 * @property float|null $weeks weeks of rent to find the tenant
 * @property int|null $fixed
 * @property int|null $marketing
 * @property string|null $answer
 * @property int|null $days
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $chosen_at
 * @property CarbonImmutable|null $stays_until
 * @property CarbonImmutable|null $leave_asked_at
 * @property string|null $leave_reason
 * @property string|null $leave_answer
 * @property CarbonImmutable|null $ended_at
 * @property int|null $listing_id
 * @property CarbonImmutable $created_at
 * @property-read Card $card
 * @property-read User $user
 * @property-read User $agent
 */
final class Ask extends Model
{
    protected $table = 'seller_asks';

    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'status' => 'asked', 'message' => null, 'percent' => null, 'weeks' => null, 'fixed' => null, 'marketing' => null, 'answer' => null, 'days' => null, 'answered_at' => null, 'chosen_at' => null, 'stays_until' => null, 'leave_asked_at' => null, 'leave_reason' => null, 'leave_answer' => null, 'ended_at' => null, 'listing_id' => null];

    protected function casts(): array
    {
        return ['contact' => 'array', 'percent' => 'float', 'weeks' => 'float', 'fixed' => 'integer', 'marketing' => 'integer', 'days' => 'integer', 'stays_until' => 'immutable_date', ...array_fill_keys(['answered_at', 'chosen_at', 'leave_asked_at', 'ended_at', 'created_at'], 'immutable_datetime')];
    }

    /** @return BelongsTo<Card, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** What the agent costs when the home sells for this, in dollars. */
    public function cost(?int $price): ?int
    {
        $fee = $this->fixed ?? ($this->percent === null || $price === null ? null : (int) round($price * $this->percent / 100));

        return $fee === null ? null : $fee + ($this->marketing ?? 0);
    }

    /** What the agent costs the owner of a rental in the first year, in dollars. */
    public function yearly(?int $rentWeek): ?int
    {
        return $rentWeek === null || $this->weeks === null ? null : (int) round($rentWeek * $this->weeks + $rentWeek * 52 * ($this->percent ?? 0) / 100) + ($this->marketing ?? 0);
    }

    /** The seller agreed to stay this long. After that day they may go at once. */
    public function isBound(): bool
    {
        return $this->status === 'chosen' && $this->stays_until !== null && $this->stays_until->isFuture();
    }
}
