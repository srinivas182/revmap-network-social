<?php

declare(strict_types=1);

namespace App\Modules\Places\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_suburbs', function (Blueprint $table): void {
            $table->id();
            // Such as ocean-grove-vic-3226. It is used in web addresses, so it never changes.
            $table->string('slug', 100)->unique();
            $table->string('name', 80);
            $table->string('state', 3);
            $table->char('postcode', 4)->index();
            $table->double('lat');
            $table->double('lng');
            $table->unsignedInteger('homes')->default(0);
        });
        DB::statement('create index place_suburbs_name on place_suburbs (lower(name) text_pattern_ops)');

        Schema::create('place_addresses', function (Blueprint $table): void {
            $table->string('pid', 20)->primary();
            $table->string('unit', 20)->nullable();
            $table->string('number', 30);
            $table->string('street', 120);
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->char('postcode', 4);
            // Small letters, in the order people type: 12 sample street geelong 3220
            $table->string('typed', 250);
            $table->double('lat');
            $table->double('lng');
        });
        DB::statement('create index place_addresses_typed on place_addresses (typed text_pattern_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('place_addresses');
        Schema::dropIfExists('place_suburbs');
    }
};
