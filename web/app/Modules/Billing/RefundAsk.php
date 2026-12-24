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
 * @property string $words
 * @property string $status
 * @property string|null $answer
 * @property CarbonImmutable $created_at
 * @property-read Bill $bill
 * @property-read User|null $user
 */
final class RefundAsk extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'waiting', 'answer' => null];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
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
