<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What SRE gives to a group when one home is sold.
 *
 * @property int $listing_id
 * @property int $group_id
 * @property int|null $user_id
 * @property string $shows
 * @property int $promised
 * @property int $given
 * @property string $status
 * @property CarbonImmutable|null $sold_at
 * @property CarbonImmutable|null $given_at
 * @property CarbonImmutable $created_at
 * @property-read Group $group
 */
final class Gift extends Model
{
    public $incrementing = false;

    protected $table = 'home_gifts';

    protected $primaryKey = 'listing_id';

    protected $guarded = [];

    protected $attributes = ['shows' => 'total', 'given' => 0, 'status' => 'chosen', 'sold_at' => null, 'given_at' => null];

    protected function casts(): array
    {
        return ['promised' => 'integer', 'given' => 'integer', 'sold_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
