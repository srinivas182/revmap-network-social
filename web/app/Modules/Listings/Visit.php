<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An open-for-inspection time.
 *
 * @property int $id
 * @property int $listing_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 */
final class Visit extends Model
{
    public $timestamps = false;

    protected $table = 'listing_visits';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
