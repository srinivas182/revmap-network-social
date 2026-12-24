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
        Schema::create('place_school_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('state', 3);
            $table->string('school', 160);
            // Such as Primary, or Secondary years 7 to 12
            $table->string('stage', 60);
            $table->unsignedSmallInteger('year');
            $table->index(['state', 'year']);
        });

        // A zone can have several pieces, and holes that belong to another school.
        Schema::create('place_school_shapes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('zone_id')->constrained('place_school_zones')->cascadeOnDelete();
            $table->boolean('is_hole')->default(false);
        });
        DB::statement('alter table place_school_shapes add column shape polygon not null');
        DB::statement('create index place_school_shapes_shape on place_school_shapes using gist (shape)');
    }

    public function down(): void
    {
        Schema::dropIfExists('place_school_shapes');
        Schema::dropIfExists('place_school_zones');
    }
};
