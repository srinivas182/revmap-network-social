<?php

declare(strict_types=1);

namespace App\Modules\Records\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a helper added waits for the owner to keep it or take it out.
        foreach (['record_photos', 'record_things'] as $one) {
            Schema::table($one, fn (Blueprint $table) => $table->boolean('is_new')->default(false));
        }

        // What a helper changed in a room, and what stood there before: {"by": "Tom", "before": {"long_m": 4.2}}
        Schema::table('record_rooms', fn (Blueprint $table) => $table->jsonb('changed')->nullable());
    }

    public function down(): void
    {
        foreach (['record_photos', 'record_things'] as $one) {
            Schema::table($one, fn (Blueprint $table) => $table->dropColumn('is_new'));
        }

        Schema::table('record_rooms', fn (Blueprint $table) => $table->dropColumn('changed'));
    }
};
