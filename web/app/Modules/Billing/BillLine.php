<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $bill_id
 * @property int|null $product_id
 * @property int|null $subject_id
 * @property string $words
 * @property int $amount
 * @property int|null $full_amount
 * @property array<string, mixed> $rule
 * @property-read Product|null $product
 * @property-read Bill $bill
 */
final class BillLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['product_id' => null, 'subject_id' => null, 'full_amount' => null, 'rule' => '{}'];

    protected function casts(): array
    {
        return ['rule' => 'array'];
    }

    /** @return BelongsTo<Bill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
