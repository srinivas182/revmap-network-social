<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // visitors, members or workers
            $table->string('who', 10);
            $table->unsignedBigInteger('home_id')->nullable();
            // Emails, phone numbers and card numbers are taken out before this is written.
            $table->string('question', 500);
            $table->text('answer');
            $table->jsonb('sources')->default('[]');
            $table->string('state', 10);
            $table->boolean('by_ai')->default(false);
            $table->boolean('helped')->nullable();
            $table->boolean('handed')->default(false);
            $table->timestampTz('created_at');
            $table->index(['state', 'created_at']);
            $table->index('created_at');
        });
        DB::statement("alter table ai_answers add constraint ai_answers_state check (state in ('found', 'answered', 'unknown', 'refused'))");

        // What SRE pays for: one row for each task and day.
        Schema::create('ai_free_days', function (Blueprint $table): void {
            $table->date('day');
            $table->string('task', 30);
            $table->unsignedInteger('uses')->default(0);
            $table->unsignedBigInteger('tokens_in')->default(0);
            $table->unsignedBigInteger('tokens_out')->default(0);
            $table->primary(['day', 'task']);
        });

        // "Did this save you time?" One voice for each person, tool and day.
        Schema::create('ai_votes', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tool', 20);
            $table->date('day');
            $table->boolean('good');
            $table->primary(['user_id', 'tool', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_votes');
        Schema::dropIfExists('ai_free_days');
        Schema::dropIfExists('ai_answers');
    }
};
