<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One home that went through Early Access, with the day of each step. It stays when the steps are over.
 *
 * @property int $id
 * @property int $listing_id
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $members_at
 * @property CarbonImmutable|null $public_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $how sold, let or off
 */
final class Run extends Model
{
    protected $table = 'early_runs';

    protected $guarded = [];

    protected $attributes = ['members_at' => null, 'public_at' => null, 'ended_at' => null, 'how' => null];

    protected function casts(): array
    {
        return array_fill_keys(['started_at', 'members_at', 'public_at', 'ended_at'], 'immutable_datetime');
    }
}
