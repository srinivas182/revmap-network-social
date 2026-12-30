<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The part of a reward that can go back with unused days. A refund takes from here first.
        Schema::table('rewards', fn (Blueprint $table) => $table->unsignedBigInteger('rest')->nullable());
        // The package ended for good, sold or not.
        Schema::table('reward_homes', fn (Blueprint $table) => $table->boolean('is_closed')->default(false));
    }

    public function down(): void
    {
        Schema::table('reward_homes', fn (Blueprint $table) => $table->dropColumn('is_closed'));
        Schema::table('rewards', fn (Blueprint $table) => $table->dropColumn('rest'));
    }
};
