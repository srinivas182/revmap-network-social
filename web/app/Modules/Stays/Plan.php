<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The fixed fee of one home.
 *
 * @property int $id
 * @property int $stay_id
 * @property string $status free, active, late, unpaid, paused or over
 * @property string $cycle month (some weeks, as HQ has set) or year
 * @property CarbonImmutable $until the first day that is not paid
 * @property int $kept days that wait while the home is paused
 * @property bool $stops
 * @property CarbonImmutable|null $tried_on
 * @property int|null $told
 * @property int|null $card_of the order whose card we use again
 * @property-read Stay $stay
 */
final class Plan extends Model
{
    protected $table = 'stay_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['until' => 'immutable_date', 'tried_on' => 'immutable_date', 'stops' => 'boolean'];
    }

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }
}
