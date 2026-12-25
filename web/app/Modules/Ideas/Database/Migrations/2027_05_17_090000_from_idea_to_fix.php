<?php

declare(strict_types=1);

namespace App\Modules\Ideas\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ideas', function (Blueprint $table): void {
            // Issues: how bad. Ideas: how much it helps, and how much work it is, from 1 to 3.
            $table->string('severity', 8)->nullable();
            $table->smallInteger('helps')->nullable();
            $table->smallInteger('work')->nullable();
            $table->smallInteger('score')->nullable();
            $table->string('score_why', 250)->nullable();
            // critical, high, medium or low: decides the thank-you.
            $table->string('level', 8)->nullable();
            // What went live for it: the file that said so, the words, and the page that proves it.
            $table->jsonb('ship')->nullable();
            $table->timestampTz('shipped_at')->nullable();
            $table->timestampTz('watch_until')->nullable();
            // It came back after we said that it was fixed.
            $table->timestampTz('back_at')->nullable();
            $table->string('back_why', 250)->nullable();
            $table->index(['step', 'score']);
            $table->index('watch_until');
        });

        Schema::create('idea_packs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('ideas');
            // A pack with a security report opens only for people who look after the platform.
            $table->boolean('is_private')->default(false);
            $table->string('path', 80)->nullable();
            $table->unsignedInteger('size');
            $table->unsignedInteger('opened')->default(0);
            $table->timestampTz('created_at');
            $table->timestampTz('gone_at')->nullable();
        });

        Schema::create('idea_summaries', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->smallInteger('every');
            $table->timestampTz('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_summaries');
        Schema::dropIfExists('idea_packs');
        Schema::table('ideas', fn (Blueprint $table) => $table->dropColumn(['severity', 'helps', 'work', 'score', 'score_why', 'level', 'ship', 'shipped_at', 'watch_until', 'back_at', 'back_why']));
    }
};
