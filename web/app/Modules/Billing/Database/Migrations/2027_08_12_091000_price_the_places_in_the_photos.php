<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The two places in the photo view had no price, so nobody could choose them. $60 for 30 days, until HQ changes it. */
    public function up(): void
    {
        foreach (DB::table('products')->where('kind', 'advert')->whereIn('rule->spot', [5, 6])->whereNotExists(fn ($price) => $price->from('product_prices')->whereColumn('product_id', 'products.id'))->pluck('id') as $id) {
            DB::table('product_prices')->insert(['product_id' => $id, 'starts_on' => today()->toDateString(), 'rows' => json_encode([['amount' => 6000]]), 'created_at' => now()]);
            DB::table('products')->where('id', $id)->update(['is_on' => true]);
        }
    }

    public function down(): void {}
};
