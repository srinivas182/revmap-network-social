<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The days that an agent chose on the package page, until the home starts. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_phase_plans', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained('listings')->cascadeOnDelete();
            $table->unsignedSmallInteger('early_days');
            $table->unsignedSmallInteger('soon_days');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_phase_plans');
    }
};
