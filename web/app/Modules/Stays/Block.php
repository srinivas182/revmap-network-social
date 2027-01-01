<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Nights that are taken. Without a calendar the owner closed them here.
 *
 * @property int $id
 * @property int $stay_id
 * @property int|null $calendar_id
 * @property int|null $trip_id a guest who booked
 * @property CarbonImmutable $starts the first night
 * @property CarbonImmutable $ends the day of leaving, which is free again
 */
final class Block extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'stay_blocks';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts' => 'immutable_date', 'ends' => 'immutable_date'];
    }
}
