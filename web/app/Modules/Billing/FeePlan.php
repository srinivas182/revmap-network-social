<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $payer_id
 * @property int $product_id
 * @property int $listing_id
 * @property int $bill_line_id
 * @property string $words
 * @property int $total
 * @property array<string, mixed> $rule
 * @property CarbonImmutable $started_on
 * @property string $status
 * @property CarbonImmutable|null $stopped_on
 * @property int|null $owner_id the owner who paid SRE directly; null when an agent or agency paid
 * @property string|null $place
 * @property CarbonImmutable|null $good_until
 * @property int|null $told_days
 * @property int $used_days days on the market before the last pause
 * @property CarbonImmutable|null $counts_from
 * @property int $back cents that go back for unused days
 * @property CarbonImmutable|null $back_at
 * @property-read Collection<int, FeePart> $parts
 * @property-read Payer $payer
 */
final class FeePlan extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'running', 'stopped_on' => null, 'owner_id' => null, 'place' => null, 'good_until' => null, 'told_days' => null, 'used_days' => 0, 'counts_from' => null, 'back' => 0, 'back_at' => null];

    protected function casts(): array
    {
        return ['rule' => 'array', 'started_on' => 'immutable_date', 'stopped_on' => 'immutable_date', 'good_until' => 'immutable_date', 'counts_from' => 'immutable_date', 'back_at' => 'immutable_datetime'];
    }

    /** @return HasMany<FeePart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(FeePart::class)->orderBy('due_on')->orderBy('id');
    }

    /** @return BelongsTo<Payer, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }
}
