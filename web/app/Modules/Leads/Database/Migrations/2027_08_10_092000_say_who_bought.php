<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who bought a home. Only the agent and the agency see it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_buyers', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained('listings')->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 25)->nullable();
            $table->foreignId('said_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_buyers');
    }
};
