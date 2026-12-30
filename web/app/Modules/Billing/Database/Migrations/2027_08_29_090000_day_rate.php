<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paid in full at the start, counted by the day, and the unused days go back (Wes, 30 December 2026).
        Schema::table('fee_plans', function (Blueprint $table): void {
            $table->unsignedSmallInteger('used_days')->default(0);
            // Empty while the home is off the market: a pause does not count.
            $table->date('counts_from')->nullable();
            $table->unsignedBigInteger('back')->default(0);
            $table->timestampTz('back_at')->nullable();
        });
        // Which home on the invoice this money goes back for.
        Schema::table('refunds', fn (Blueprint $table) => $table->foreignId('bill_line_id')->nullable()->constrained('bill_lines')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('refunds', fn (Blueprint $table) => $table->dropConstrainedForeignId('bill_line_id'));
        Schema::table('fee_plans', fn (Blueprint $table) => $table->dropColumn(['used_days', 'counts_from', 'back', 'back_at']));
    }
};
