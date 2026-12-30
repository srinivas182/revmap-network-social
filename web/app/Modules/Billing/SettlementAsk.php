<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bill_id
 * @property int|null $user_id
 * @property string $lender
 * @property string $status asked, yes, no or gone
 * @property string|null $reference
 * @property string|null $reason
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $created_at
 * @property-read Bill $bill
 * @property-read User|null $user
 */
final class SettlementAsk extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'asked', 'reference' => null, 'reason' => null, 'decided_by' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
