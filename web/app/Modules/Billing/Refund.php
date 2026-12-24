<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string|null $number
 * @property int $bill_id
 * @property int|null $user_id
 * @property int $amount
 * @property int $gst
 * @property string $reason
 * @property string $status
 * @property string|null $stripe_id
 * @property string|null $problem
 * @property string|null $xero_id
 * @property string|null $xero_problem
 * @property CarbonImmutable $created_at
 * @property-read Bill $bill
 */
final class Refund extends Model
{
    protected $guarded = [];

    protected $attributes = ['number' => null, 'status' => 'waiting', 'stripe_id' => null, 'problem' => null, 'xero_id' => null, 'xero_problem' => null];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
