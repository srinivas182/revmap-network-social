<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One card payment of a guest into the owner's own Stripe account.
 *
 * @property int $id
 * @property int $stay_trip_id
 * @property string $session
 * @property int $cents
 * @property int $back cents that went back to the guest
 * @property string $status open or paid
 * @property-read StayTrip $trip
 */
final class Payment extends Model
{
    protected $table = 'stay_trip_payments';

    protected $guarded = [];

    /** @return BelongsTo<StayTrip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(StayTrip::class, 'stay_trip_id');
    }
}
