<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Two places in the photo view, not on sale until Admin gives them a price. The strip under the photos moved to the end of the page. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')->where(['kind' => 'advert', 'name' => 'Under the photos'])->update(['name' => 'End of the page']);
        $first = DB::table('products')->where('kind', 'advert')->orderBy('id')->first();

        if ($first === null) {
            return;
        }

        foreach ([5 => 'In the photo list', 6 => 'After the last photo'] as $spot => $name) {
            if (! DB::table('products')->where('kind', 'advert')->whereRaw("(rule->>'spot')::int = ?", [$spot])->exists()) {
                DB::table('products')->insert(['kind' => 'advert', 'name' => $name, 'position' => 100 + $spot, 'is_on' => false, 'rule' => json_encode([...(array) json_decode((string) $first->rule, true), 'spot' => $spot]), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void {}
};
