<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A calendar of another site for one stay. We read it again and again, so nobody books a night twice.
 *
 * @property int $id
 * @property int $stay_id
 * @property string $name
 * @property string $url
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $failed_at the first time that it did not answer, since it last did
 * @property string|null $problem
 * @property CarbonImmutable|null $told_at
 * @property CarbonImmutable $created_at
 * @property-read Stay $stay
 */
final class Calendar extends Model
{
    protected $table = 'stay_calendars';

    protected $guarded = [];

    protected $hidden = ['url'];

    protected function casts(): array
    {
        return ['url' => 'encrypted', 'read_at' => 'immutable_datetime', 'failed_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Stay, $this> */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }
}
