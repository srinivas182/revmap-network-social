<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('record_photos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('position')->default(0);
            // AI chose the room, and nobody looked at it yet.
            $table->boolean('by_ai')->default(false);
        });
        Schema::table('record_helpers', function (Blueprint $table): void {
            // The whole home: every room, also the ones that come later.
            $table->boolean('whole')->default(false);
            // The owner said that AI may look at the photos of this helper.
            $table->boolean('sorts')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('record_photos', fn (Blueprint $table) => $table->dropColumn(['position', 'by_ai']));
        Schema::table('record_helpers', fn (Blueprint $table) => $table->dropColumn(['whole', 'sorts']));
    }
};
