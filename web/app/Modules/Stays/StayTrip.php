<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stay of one guest. The guest booked with the owner and told us, and the owner says whether it is so.
 *
 * @property int $id
 * @property int $stay_id
 * @property int $guest_id
 * @property CarbonImmutable $arrive
 * @property CarbonImmutable $leave
 * @property int $guests
 * @property int|null $total dollars, as our page showed it
 * @property string $status paying, asked, confirmed, refused or cancelled
 * @property string|null $words why not, from the owner
 * @property int $terms the version the guest agreed to
 * @property int|null $thread_id
 * @property string|null $session
 * @property int|null $paid cents, to the owner's own account
 * @property string|null $early_at a time before the usual one, after a yes of the owner
 * @property string|null $late_at
 * @property string|null $problem a key of WRONG, while nobody solved it
 * @property CarbonImmutable|null $problem_at
 * @property CarbonImmutable|null $problem_told_at
 * @property CarbonImmutable|null $told_rest_at
 * @property CarbonImmutable|null $told_out_at
 * @property CarbonImmutable|null $there_at the guest says they were there, after the owner said they did not come
 * @property int|null $extends_id a question to stay longer, and the trip it belongs to
 * @property bool $ended_by_owner
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable|null $asked_again_at
 * @property CarbonImmutable|null $told_way_at
 * @property CarbonImmutable|null $asked_review_at
 * @property bool $shows_friends
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Stay $stay
 * @property-read User $guest
 */
final class StayTrip extends Model
{
    /** Days after leaving in which guest and owner can still write, such as for something left behind. */
    public const CHAT_AFTER = 2;

    /** What can be wrong while somebody is there. */
    public const WRONG = ['in' => 'I cannot get in', 'broken' => 'Something is broken', 'clean' => 'It is not clean', 'other-home' => 'It is not as it was shown', 'safe' => 'I do not feel safe', 'other' => 'Something else'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [...array_fill_keys(['arrive', 'leave'], 'immutable_date'), ...array_fill_keys(['decided_at', 'asked_again_at', 'told_way_at', 'asked_review_at', 'problem_at', 'problem_told_at', 'told_rest_at', 'told_out_at', 'there_at'], 'immutable_datetime'), 'shows_friends' => 'boolean', 'ended_by_owner' => 'boolean'];
    }

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /** @return BelongsTo<User, $this> */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function nights(): int
    {
        return (int) $this->arrive->diffInDays($this->leave);
    }

    public function days(): string
    {
        return $this->arrive->format('D j M').' to '.$this->leave->format('D j M');
    }

    public function isHere(): bool
    {
        return $this->status === 'confirmed' && Nights::today()->betweenIncluded($this->arrive, $this->leave->addDay());
    }

    /** How to get in is shown from the day before, and not weeks ahead. */
    public function isNear(): bool
    {
        return Nights::today()->greaterThanOrEqualTo($this->arrive->subDay()) && Nights::today()->lessThanOrEqualTo($this->leave);
    }
}
