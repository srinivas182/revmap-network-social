<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one of them says after a stay.
 *
 * @property int $id
 * @property int $stay_trip_id
 * @property int $stay_id
 * @property string $side guest or owner
 * @property int $stars
 * @property string|null $words
 * @property CarbonImmutable|null $shown_at
 * @property string|null $answer
 * @property CarbonImmutable|null $hidden_at
 * @property CarbonImmutable $created_at
 * @property-read StayTrip $trip
 */
final class Review extends Model
{
    /** Days after the last day in which both can write. */
    public const DAYS = 14;

    /** The only reasons to take one off. A bad review is not one of them. */
    public const WHY = ['fake' => 'It is not about a real stay', 'rude' => 'It insults or threatens somebody', 'private' => 'It tells private things, such as an address or a phone number', 'law' => 'It is against the law'];

    protected $table = 'stay_reviews';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['shown_at' => 'immutable_datetime', 'answered_at' => 'immutable_datetime', 'hidden_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StayTrip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(StayTrip::class, 'stay_trip_id');
    }

    /** @return Builder<self> what everybody may read about homes */
    public static function open(): Builder
    {
        return self::query()->where('side', 'guest')->whereNotNull('shown_at')->whereNull('hidden_at');
    }
}
