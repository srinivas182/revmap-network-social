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
        // A round keeps the rules of the day it opened, whatever SRE changes later.
        Schema::table('offer_rounds', function (Blueprint $table): void {
            $table->unsignedSmallInteger('late_hours')->default(2);
            $table->boolean('may_lower')->default(false);
            $table->boolean('may_return')->default(false);
        });

        // The law on offers differs by state. The careful choice is the first one: no state shows the highest price.
        Schema::create('offer_states', function (Blueprint $table): void {
            $table->string('state', 3)->primary();
            $table->boolean('is_open')->default(true);
            $table->boolean('may_show_best')->default(false);
            $table->string('note', 300)->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        DB::table('offer_states')->insert(array_map(fn (string $state): array => ['state' => $state], ['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT']));
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_states');
        Schema::table('offer_rounds', fn (Blueprint $table) => $table->dropColumn(['late_hours', 'may_lower', 'may_return']));
    }
};
