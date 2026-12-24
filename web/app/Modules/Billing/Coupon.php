<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property int|null $percent
 * @property int|null $amount
 * @property int|null $product_id
 * @property CarbonImmutable|null $ends_on
 * @property int|null $most
 * @property bool $is_on
 */
final class Coupon extends Model
{
    protected $guarded = [];

    protected $attributes = ['percent' => null, 'amount' => null, 'product_id' => null, 'ends_on' => null, 'most' => null, 'is_on' => true];

    protected function casts(): array
    {
        return ['ends_on' => 'immutable_date', 'is_on' => 'boolean'];
    }

    public function used(): int
    {
        // An order that is being paid right now holds its place.
        return Bill::query()->where('coupon_id', $this->id)->where(fn ($any) => $any->whereNotIn('status', ['cart', 'cancelled'])->orWhere(fn ($cart) => $cart->where('status', 'cart')->where('updated_at', '>', now()->subMinutes(35))))->count();
    }

    public function problem(): ?string
    {
        return match (true) {
            ! $this->is_on, $this->ends_on !== null && $this->ends_on->lt(Product::today()) => 'This code has ended.',
            $this->most !== null && $this->used() >= $this->most => 'This code has been used up.',
            default => null,
        };
    }
}
