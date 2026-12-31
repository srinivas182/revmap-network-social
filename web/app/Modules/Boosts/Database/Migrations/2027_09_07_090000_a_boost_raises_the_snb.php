<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boosts', function (Blueprint $table): void {
            // Whole dollars on top of the SNB, and the SNB that the home had before the first raise. Empty for a boost by the day.
            $table->unsignedInteger('raise')->nullable();
            $table->unsignedInteger('base')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('boosts', fn (Blueprint $table) => $table->dropColumn(['raise', 'base']));
    }
};
