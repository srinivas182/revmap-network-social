<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An agent says which agency they work for, and the agency says yes or no. More is known of agencies and groups. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained('agencies')->cascadeOnDelete();
            $table->string('status', 12)->default('waiting');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['agency_id', 'status']);
        });

        Schema::table('agency_profiles', function (Blueprint $table): void {
            $table->string('email', 190)->nullable();
            $table->string('contact', 120)->nullable();
        });

        Schema::table('checks', function (Blueprint $table): void {
            $table->string('trading_name', 120)->nullable();
            $table->string('title', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('checks', fn (Blueprint $table) => $table->dropColumn(['trading_name', 'title']));
        Schema::table('agency_profiles', fn (Blueprint $table) => $table->dropColumn(['email', 'contact']));
        Schema::dropIfExists('agency_requests');
    }
};
