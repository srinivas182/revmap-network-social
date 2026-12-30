<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestampTz('noted_at')->nullable();
            // When the visitor said stop.
            $table->timestampTz('quiet_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['noted_at', 'quiet_at']));
    }
};
