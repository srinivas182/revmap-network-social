<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The agent chooses if buyers see what it costs to buy this home.
        Schema::table('listings', function (Blueprint $table): void {
            $table->boolean('show_costs')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('show_costs');
        });
    }
};
