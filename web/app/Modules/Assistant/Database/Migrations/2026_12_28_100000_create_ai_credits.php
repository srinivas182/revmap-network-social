<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One purse for an agency, or for one person who works alone.
        Schema::create('ai_purses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            // The month the free credits belong to, such as 2026-12.
            $table->char('month', 7);
            $table->unsignedInteger('free');
            // Bought or given. These never end.
            $table->unsignedInteger('extra')->default(0);
            $table->timestampTz('asked_at')->nullable();
            $table->timestampsTz();
        });

        // Every credit that came or went. Lines are added, never changed, except a use that is still running.
        Schema::create('ai_uses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purse_id')->constrained('ai_purses')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // A task, or "added"
            $table->string('task', 30);
            $table->integer('free')->default(0);
            $table->integer('extra')->default(0);
            // running, done or returned
            $table->string('status', 10);
            $table->string('note', 300)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->timestampTz('created_at');
            $table->index(['purse_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('ai_limits', function (Blueprint $table): void {
            $table->foreignId('purse_id')->constrained('ai_purses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('month_limit');
            $table->primary(['purse_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['ai_limits', 'ai_uses', 'ai_purses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
