<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing that an owner pays to SRE: a month, a year, a boost or a featured place.
 *
 * @property int $id
 * @property int|null $stay_id
 * @property int $user_id
 * @property string $what
 * @property int $cents with GST
 * @property string $status open, paid or dropped
 * @property CarbonImmutable|null $ends
 * @property CarbonImmutable|null $paid_at
 */
final class Order extends Model
{
    public const WORDS = ['month' => 'one month', 'year' => 'one year', 'boost' => 'boost for one month', 'feature' => 'featured for one month'];

    protected $table = 'stay_orders';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ends' => 'immutable_date', 'paid_at' => 'immutable_datetime'];
    }
}
