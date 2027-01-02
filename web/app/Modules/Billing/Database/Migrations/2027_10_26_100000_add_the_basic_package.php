<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Where the packages are there already, Basic comes too, for 60% less than the normal package. It is on sale at once, as Wes agreed to it. A new site gets it with the others. */
return new class extends Migration
{
    public function up(): void
    {
        $packages = DB::table('products')->where('kind', 'listing');

        if (! (clone $packages)->exists() || (clone $packages)->where('rule->campaign', 'basic')->exists()) {
            return;
        }

        $id = DB::table('products')->insertGetId([
            'kind' => 'listing', 'name' => 'Basic', 'summary' => 'A small card, for less.', 'position' => 35, 'is_on' => true, 'created_at' => now(), 'updated_at' => now(),
            'points' => json_encode(['Paid once, and it stays until it is sold', 'Its own page on the site', 'A small card, under the other homes', 'A smaller bonus for sharing (SNB)']),
            'rule' => json_encode(['campaign' => 'basic', 'first' => 100, 'split' => ['admin' => 8000, 'levels' => [6500, 1200, 800, 600, 500, 400], 'social' => 4000, 'raise' => 5000]]),
        ]);
        DB::table('product_prices')->insert(['product_id' => $id, 'starts_on' => now('Australia/Melbourne')->toDateString(), 'rows' => json_encode([['less' => 60]]), 'created_at' => now()]);
    }

    public function down(): void
    {
        DB::table('products')->where('kind', 'listing')->where('rule->campaign', 'basic')->whereNotExists(fn ($line) => $line->from('bill_lines')->whereColumn('product_id', 'products.id'))->delete();
    }
};
