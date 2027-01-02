<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['search_homes', 'search_early'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('basic')->default(false);
            });
            DB::statement("create index {$name}_basic on {$name} (market, since, listing_id) where basic");
        }
    }

    public function down(): void
    {
        foreach (['search_homes', 'search_early'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('basic'));
        }
    }
};
