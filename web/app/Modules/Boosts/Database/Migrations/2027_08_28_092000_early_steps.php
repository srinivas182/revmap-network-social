<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Step 1 of Early Access is for agents and buyers agents only (Wes, 30 December 2026). Null: a home from before, open to members.
        Schema::table('home_phases', function (Blueprint $table): void {
            $table->timestampTz('agents_until')->nullable();
            // "Coming soon": people outside read the suburb, the bedrooms and the opening day. Off unless the agent wants it.
            $table->boolean('is_teased')->default(false);
        });

        Schema::table('home_phase_plans', function (Blueprint $table): void {
            $table->unsignedSmallInteger('agent_days')->nullable();
            $table->boolean('is_teased')->default(false);
        });

        // One time that a home went through Early Access. It stays after the home is sold, for the report and the list of suburbs.
        Schema::create('early_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->timestampTz('started_at');
            $table->timestampTz('members_at')->nullable();
            $table->timestampTz('public_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('how', 12)->nullable();
            $table->timestampsTz();
            $table->index(['listing_id', 'ended_at']);
            $table->index(['state', 'postcode', 'suburb']);
        });

        // A member shows one home to one person. Several members may ask the same person; the first yes counts.
        Schema::create('early_invites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->string('email');
            $table->char('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestampTz('accepted_at')->nullable();
            $table->boolean('is_first')->default(false);
            $table->timestampsTz();
            $table->unique(['listing_id', 'invited_by', 'email']);
            $table->index(['user_id', 'accepted_at']);
            $table->index(['invited_by', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_invites');
        Schema::dropIfExists('early_runs');
        Schema::table('home_phase_plans', fn (Blueprint $table) => $table->dropColumn(['agent_days', 'is_teased']));
        Schema::table('home_phases', fn (Blueprint $table) => $table->dropColumn(['agents_until', 'is_teased']));
    }
};
