<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Most people sign in with a passkey or a code, so a password is optional.
            $table->string('password')->nullable()->change();
            $table->string('phone', 20)->nullable()->index();
            $table->timestampTz('phone_verified_at')->nullable();
            $table->boolean('two_step')->default(false);
            $table->string('last_role', 20)->nullable();
            // Parts of Admin this person may open. Empty means every part.
            $table->jsonb('staff_areas')->nullable();
            // Rewards pay the people who introduced a member, so this is kept from the first day.
            $table->string('share_code', 12)->nullable()->unique();
            $table->foreignId('introduced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('suspended_at')->nullable();
        });

        Schema::table('audit_log', function (Blueprint $table): void {
            $table->string('acting_as', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_log', fn (Blueprint $table) => $table->dropColumn('acting_as'));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('introduced_by');
            $table->dropColumn(['phone', 'phone_verified_at', 'two_step', 'last_role', 'staff_areas', 'share_code', 'last_seen_at', 'suspended_at']);
        });
    }
};
