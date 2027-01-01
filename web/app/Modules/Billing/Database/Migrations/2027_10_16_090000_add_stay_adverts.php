<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The six places for adverts on stays. Off until HQ looks at each price and turns it on. They start with the price of the same place at a home. */
    public function up(): void
    {
        foreach ([1 => 'Stays, end of the page', 2 => 'Stays, under the photos', 3 => 'Stays, right side, top', 4 => 'Stays, right side, below', 5 => 'Stays, between homes in a search', 6 => 'Stays, after the last room'] as $spot => $name) {
            $like = DB::table('products')->where('kind', 'advert')->whereRaw("(rule->>'spot')::int = ?", [$spot])->first();

            if ($like === null || DB::table('products')->where('kind', 'advert')->whereRaw("(rule->>'spot')::int = ?", [$spot + 10])->exists()) {
                continue;
            }

            $id = DB::table('products')->insertGetId(['kind' => 'advert', 'name' => $name, 'position' => 110 + $spot, 'is_on' => false, 'rule' => json_encode([...(array) json_decode((string) $like->rule, true), 'spot' => $spot + 10]), 'created_at' => now(), 'updated_at' => now()]);
            $price = DB::table('product_prices')->where('product_id', $like->id)->where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->first();
            $rows = array_values(array_filter((array) json_decode((string) ($price->rows ?? '[]'), true), fn (mixed $one): bool => is_array($one) && ($one['postcode'] ?? null) === null));
            $rows === [] || DB::table('product_prices')->insert(['product_id' => $id, 'starts_on' => now()->toDateString(), 'rows' => json_encode($rows), 'created_at' => now()]);
        }
    }

    public function down(): void {}
};
