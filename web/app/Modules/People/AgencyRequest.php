<?php

declare(strict_types=1);

namespace App\Modules\People;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agent asks to be in the team of an agency.
 *
 * @property int $id
 * @property int $membership_id
 * @property int $agency_id
 * @property string $status waiting, yes or no
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property-read Membership $membership
 * @property-read Agency $agency
 */
final class AgencyRequest extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'decided_by' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return BelongsTo<Agency, $this> */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }
}
