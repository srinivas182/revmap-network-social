<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an agent pays when the home of a referred seller is sold, or when a referred tenant moved in.
 *
 * @property int $id
 * @property int $referral_id
 * @property string $kind seller, tenant or tenant-commercial
 * @property int $price
 * @property int $rate
 * @property int $amount
 * @property int $divided
 * @property int|null $bill_id
 * @property string $status
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable $created_at
 * @property-read Referral $referral
 */
final class SellerBonus extends Model
{
    public const STATES = ['waiting' => 'No invoice yet', 'billed' => 'Invoice sent', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    protected $table = 'seller_bonuses';

    protected $guarded = [];

    protected $attributes = ['kind' => 'seller', 'divided' => 0, 'bill_id' => null, 'status' => 'waiting', 'paid_at' => null, 'ready_at' => null];

    protected function casts(): array
    {
        return ['price' => 'integer', 'rate' => 'integer', 'amount' => 'integer', 'divided' => 'integer', 'paid_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Referral, $this> */
    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }
}
