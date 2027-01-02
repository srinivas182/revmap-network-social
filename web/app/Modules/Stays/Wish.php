<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a guest with a booking asks the owner.
 *
 * @property int $id
 * @property int $stay_trip_id
 * @property 'early'|'late'|'dates' $kind
 * @property CarbonImmutable|null $arrive
 * @property CarbonImmutable|null $leave
 * @property int $extra dollars
 * @property string $status asked, yes, no, gone (nobody answered) or back (the guest took it back)
 * @property string|null $words
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read StayTrip $trip
 */
final class Wish extends Model
{
    protected $table = 'stay_wishes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['arrive' => 'immutable_date', 'leave' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StayTrip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(StayTrip::class, 'stay_trip_id');
    }

    /** In the words of both sides. */
    public function what(): string
    {
        return match ($this->kind) {
            'early' => "arrive at {$this->trip->stay->early_from}", 'late' => "leave at {$this->trip->stay->late_until}",
            default => "other days, {$this->arrive?->format('D j M')} to {$this->leave?->format('D j M')}",
        };
    }

    public function price(): string
    {
        return match (true) {
            $this->extra > 0 => Fees::money($this->extra * 100).' more', $this->extra < 0 => Fees::money(-$this->extra * 100).' less', default => 'the same price',
        };
    }
}
