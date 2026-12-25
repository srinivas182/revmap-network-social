<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $listing_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $early_until
 * @property CarbonImmutable $soon_until
 * @property CarbonImmutable|null $told_at
 */
final class Phase extends Model
{
    public $incrementing = false;

    protected $table = 'home_phases';

    protected $primaryKey = 'listing_id';

    protected $guarded = [];

    protected function casts(): array
    {
        return array_fill_keys(['started_at', 'early_until', 'soon_until', 'told_at'], 'immutable_datetime');
    }
}
