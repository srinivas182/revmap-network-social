<?php

declare(strict_types=1);

namespace App\Modules\People;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Details a person sent so SRE can approve a role. A renewal is a new check.
 *
 * @property int $id
 * @property int $membership_id
 * @property string $status waiting, more, approved or refused
 * @property string|null $business_name
 * @property string|null $trading_name the name people know, when it is another one
 * @property string|null $title what they are in the group, such as treasurer
 * @property string $abn
 * @property array{found: bool, active: bool, name: string|null, type: string|null, state: string|null, gst: bool}|null $abn_result
 * @property string|null $licence_number
 * @property string|null $licence_state
 * @property CarbonImmutable|null $licence_expires_on
 * @property string|null $register_link the register of the state
 * @property string|null $portal_link their profile on a large property site
 * @property string|null $website_link their page on the website of the agency
 * @property string|null $reason
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property-read Membership $membership
 * @property-read Collection<int, CheckDocument> $documents
 */
final class Check extends Model
{
    protected $guarded = [];

    protected $attributes = ['trading_name' => null, 'title' => null, 'reason' => null, 'decided_at' => null, 'decided_by' => null, 'abn_result' => null, 'licence_number' => null, 'licence_state' => null, 'licence_expires_on' => null, 'business_name' => null, 'register_link' => null, 'portal_link' => null, 'website_link' => null];

    protected function casts(): array
    {
        return ['abn_result' => 'array', 'licence_expires_on' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return HasMany<CheckDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(CheckDocument::class);
    }
}
