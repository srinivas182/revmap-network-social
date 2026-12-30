<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A package that the owner bought before the home is listed. Its months start on the day the home goes live.
 *
 * @property int $id
 * @property int $user_id
 * @property int $bill_id
 * @property int $bill_line_id
 * @property int $product_id
 * @property string $place
 * @property string $address
 * @property string $back
 * @property CarbonImmutable|null $paid_at
 * @property int|null $listing_id
 * @property CarbonImmutable|null $used_at
 * @property-read Bill $bill
 * @property-read BillLine $line
 * @property-read Product $product
 */
final class Prepaid extends Model
{
    protected $table = 'prepaid_packages';

    protected $guarded = [];

    protected $attributes = ['paid_at' => null, 'listing_id' => null, 'used_at' => null];

    protected function casts(): array
    {
        return ['paid_at' => 'immutable_datetime', 'used_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<BillLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(BillLine::class, 'bill_line_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return Builder<self> paid, not used, and not paid back */
    public static function ready(): Builder
    {
        return self::query()->whereNotNull('paid_at')->whereNull('used_at')->whereHas('bill', fn (Builder $bill) => $bill->where('status', 'paid')->where(fn (Builder $any) => $any->where('total', 0)->orWhereColumn('refunded', '<', 'total')));
    }
}
