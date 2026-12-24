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
        Schema::create('place_schools', function (Blueprint $table): void {
            // ACARA's own number for the school. It stays the same every year.
            $table->unsignedInteger('id')->primary();
            $table->string('slug', 220)->unique();
            $table->string('name', 160);
            $table->string('suburb', 80);
            $table->string('state', 3)->index();
            $table->string('postcode', 4);
            // primary, secondary, combined or special
            $table->string('type', 10);
            // government, catholic, independent or other
            $table->string('sector', 12);
            $table->float('lat', 53);
            $table->float('lng', 53);
            $table->timestampTz('loaded_at');
            $table->index(['lat', 'lng']);
        });
        DB::statement('create index place_schools_name on place_schools (lower(name) text_pattern_ops)');
        DB::statement('create index place_school_zones_school on place_school_zones (state, lower(school))');
    }

    public function down(): void
    {
        DB::statement('drop index if exists place_school_zones_school');
        Schema::dropIfExists('place_schools');
    }
};
