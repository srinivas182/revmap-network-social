<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table): void {
            $table->id();
            // Who knows this person. The role is the one they used that day.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 20);
            // buyer, tenant, seller or investor
            $table->string('kind', 10);
            // new, offered, working, listed, won or lost
            $table->string('step', 10)->default('new');
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('street', 120)->nullable();
            $table->string('suburb', 100)->nullable();
            $table->string('state', 3)->nullable();
            $table->char('postcode', 4)->nullable();
            $table->string('words', 600)->nullable();
            // The exact words that were ticked.
            $table->string('agreed', 400);
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ended_why', 200)->nullable();
            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
            $table->index(['step', 'id']);
            $table->index(['agent_id', 'step']);
            $table->index('listing_id');
        });

        // What happened to it, for SRE and for the person who sent it.
        Schema::create('referral_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('step', 10);
            $table->string('words', 200)->nullable();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_steps');
        Schema::dropIfExists('referrals');
    }
};
