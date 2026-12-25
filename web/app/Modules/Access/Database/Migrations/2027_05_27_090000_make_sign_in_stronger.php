<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authenticators', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->text('secret');
            // A code works once: the time it belongs to is kept.
            $table->unsignedBigInteger('last_step')->default(0);
            $table->timestamps();
        });

        Schema::create('backup_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('hash', 64);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'hash']);
        });

        Schema::table('signed_in_devices', function (Blueprint $table): void {
            $table->timestamp('trusted_until')->nullable();
            $table->string('country', 2)->nullable();
            // The question "Was this you?" that we sent by email.
            $table->string('question_hash', 64)->nullable()->unique();
            $table->timestamp('asked_at')->nullable();
            $table->string('answer', 3)->nullable();
        });

        Schema::table('users', function (Blueprint $table): void {
            // After "No, not me": only a code by email opens the account again.
            $table->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('locked_at'));
        Schema::table('signed_in_devices', fn (Blueprint $table) => $table->dropColumn(['trusted_until', 'country', 'question_hash', 'asked_at', 'answer']));
        Schema::dropIfExists('backup_codes');
        Schema::dropIfExists('authenticators');
    }
};
