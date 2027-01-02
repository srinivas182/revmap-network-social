<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Residential, commercial, rural: one or more. Empty means that we never asked, and counts as residential.
        Schema::table('agent_profiles', function (Blueprint $table): void {
            $table->jsonb('works_in')->nullable();
            // Off takes “Cost to buy” from all homes of this agent at once.
            $table->boolean('show_costs')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table): void {
            $table->dropColumn(['works_in', 'show_costs']);
        });
    }
};
