<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing that an owner pays to SRE: some weeks, a year, a boost or a featured place.
 *
 * @property int $id
 * @property int|null $stay_id
 * @property int $user_id
 * @property string $what
 * @property int $cents with GST
 * @property int $weeks how long it lasts, when it is not a year
 * @property string $status open, paid or dropped
 * @property CarbonImmutable|null $ends
 * @property CarbonImmutable|null $paid_at
 */
final class Order extends Model
{
    public const WHAT = ['month', 'year', 'boost', 'feature'];

    protected $table = 'stay_orders';

    protected $guarded = [];

    public function words(): string
    {
        $time = Fees::time($this->weeks);

        return match ($this->what) {
            'year' => 'one year', 'boost' => "boost for {$time}", 'feature' => "featured for {$time}", default => $time,
        };
    }

    protected function casts(): array
    {
        return ['ends' => 'immutable_date', 'paid_at' => 'immutable_datetime'];
    }
}
