<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Another company pays SRE now, and the person pays that company when the home settles (Wes, 30 December 2026).
        Schema::create('settlement_asks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->unique()->constrained('bills')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The name of that day, so a second company later changes nothing here.
            $table->string('lender', 80);
            $table->string('status', 10)->default('asked')->index();
            $table->string('reference', 80)->nullable();
            $table->string('reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_asks');
    }
};
