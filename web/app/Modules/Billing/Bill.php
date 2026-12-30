<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string|null $number
 * @property int $payer_id
 * @property int|null $user_id
 * @property int|null $agency_id where it was bought
 * @property string $status
 * @property Kind $kind
 * @property int $total
 * @property int $gst
 * @property int $refunded
 * @property int|null $coupon_id
 * @property int $discount
 * @property array{name: string, abn: string|null, address: string|null, email: string|null, gst: bool}|null $seller
 * @property array{name: string, abn: string|null, email: string}|null $buyer
 * @property CarbonImmutable|null $issued_on
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $paid_at
 * @property int $tries
 * @property CarbonImmutable|null $try_at
 * @property string|null $problem
 * @property string|null $session
 * @property string|null $intent
 * @property string|null $paid_with
 * @property string|null $xero_id
 * @property CarbonImmutable|null $xero_paid_at
 * @property string|null $xero_problem
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $user
 * @property-read Payer $payer
 * @property-read Collection<int, BillLine> $lines
 * @property-read Collection<int, Refund> $refunds
 */
final class Bill extends Model
{
    /** Sent and not paid yet. */
    public const OWED = ['open', 'moving', 'late'];

    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'number' => null, 'status' => 'cart', 'refunded' => 0, 'coupon_id' => null, 'discount' => 0, 'seller' => null, 'buyer' => null, 'issued_on' => null, 'due_on' => null, 'paid_at' => null, 'tries' => 0, 'try_at' => null, 'problem' => null, 'session' => null, 'intent' => null, 'paid_with' => null, 'xero_id' => null, 'xero_paid_at' => null, 'xero_problem' => null];

    protected function casts(): array
    {
        return ['kind' => Kind::class, 'seller' => 'array', 'buyer' => 'array', 'issued_on' => 'immutable_date', 'due_on' => 'immutable_date', 'paid_at' => 'immutable_datetime', 'try_at' => 'immutable_datetime', 'xero_paid_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Payer, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BillLine::class)->orderBy('id');
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    public function words(): string
    {
        $first = (string) $this->lines->first()?->words;

        return $this->lines->count() > 1 ? $first.' and '.($this->lines->count() - 1).' more' : $first;
    }

    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, $cents % 100 === 0 ? 0 : 2);
    }
}
