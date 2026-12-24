<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->char('token', 40)->unique();
            // Made on the agent's phone, so a visitor who was sent twice over a weak signal is kept once.
            $table->uuid('key')->nullable()->unique();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('visit_id')->nullable()->constrained('listing_visits')->nullOnDelete();
            $table->boolean('is_private')->default(false);
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->string('name', 80);
            $table->string('email', 190)->nullable()->index();
            $table->string('phone', 20)->nullable();
            $table->unsignedSmallInteger('people')->default(1);
            $table->string('agreed', 400)->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 10);
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->string('reason', 300)->nullable();
            $table->timestampTz('came_at')->nullable();
            $table->string('came_by', 6)->nullable();
            $table->jsonb('feedback')->nullable();
            $table->timestampTz('thanked_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('texted_at')->nullable();
            $table->timestampTz('agent_told_at')->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampsTz();
            $table->index(['agent_id', 'starts_at']);
            $table->index(['agency_id', 'starts_at']);
            $table->index(['visit_id', 'status']);
            $table->index(['status', 'starts_at']);
            $table->index('person_id');
        });

        Schema::create('visit_doors', function (Blueprint $table): void {
            $table->foreignId('visit_id')->primary()->constrained('listing_visits')->cascadeOnDelete();
            $table->char('code', 10)->unique();
            $table->timestampTz('created_at');
        });

        Schema::create('visit_hours', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('is_on')->default(false);
            $table->jsonb('days');
            $table->unsignedSmallInteger('minutes')->default(30);
            $table->unsignedSmallInteger('notice_hours')->default(24);
            $table->timestampsTz();
        });

        Schema::create('calendar_links', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('token', 40)->unique();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        foreach (['calendar_links', 'visit_hours', 'visit_doors', 'bookings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
