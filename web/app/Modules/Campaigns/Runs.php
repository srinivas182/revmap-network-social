<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A campaign that somebody switched, on or off.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $campaign
 * @property bool $is_on
 * @property string|null $own
 * @property int|null $by_user_id
 * @property CarbonImmutable|null $turned_on_at
 */
final class Runs extends Model
{
    protected $table = 'campaign_switches';

    protected $guarded = [];

    protected $attributes = ['is_on' => false, 'own' => null, 'agency_id' => null, 'user_id' => null];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'turned_on_at' => 'immutable_datetime'];
    }
}
