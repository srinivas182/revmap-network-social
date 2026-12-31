<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $fee_plan_id
 * @property CarbonImmutable|null $from_on
 * @property CarbonImmutable|null $to_on
 * @property CarbonImmutable $due_on
 * @property int $amount
 * @property string $status
 * @property int|null $bill_id
 * @property string|null $why why it is due, for the invoice
 * @property bool $is_first the first payment of a home, when it goes on the monthly bill
 * @property CarbonImmutable|null $told_at
 * @property-read FeePlan $plan
 */
final class FeePart extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['from_on' => null, 'to_on' => null, 'status' => 'waiting', 'bill_id' => null, 'is_first' => false, 'told_at' => null];

    protected function casts(): array
    {
        return ['from_on' => 'immutable_date', 'to_on' => 'immutable_date', 'due_on' => 'immutable_date', 'is_first' => 'boolean', 'told_at' => 'immutable_datetime'];
    }

    /** Which payment this is, for the invoice and for the list of what comes. */
    public function words(): string
    {
        return $this->is_first ? 'first payment' : ($this->from_on === null ? ($this->why ?? 'the rest, after '.Campaign::REST_AFTER.' days') : "{$this->from_on->format('j M')} to {$this->to_on?->format('j M')}");
    }

    /** @return BelongsTo<FeePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(FeePlan::class, 'fee_plan_id');
    }
}
