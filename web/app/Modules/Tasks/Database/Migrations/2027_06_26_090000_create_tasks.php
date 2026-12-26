<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('for_user_id')->constrained('users')->cascadeOnDelete();
            // Null: a workflow of SRE or of an agency made it.
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            // own, team, client or staff
            $table->string('kind', 6)->default('own');
            $table->string('title', 160);
            $table->text('details')->nullable();
            // What it is about, such as a lead or a home, and the page of it.
            $table->string('about', 200)->nullable();
            $table->string('link', 200)->nullable();
            $table->date('due_on')->nullable();
            $table->time('due_at')->nullable();
            $table->boolean('is_urgent')->default(false);
            // day, week or month
            $table->string('repeats', 5)->nullable();
            $table->jsonb('steps')->default('[]');
            // The person has a question, so whoever gave it must answer.
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            // The same piece of work of a workflow is made once.
            $table->string('key', 120)->nullable()->unique();
            $table->timestampsTz();
            $table->index(['for_user_id', 'done_at', 'due_on']);
            $table->index(['by_user_id', 'done_at']);
            $table->index(['agency_id', 'done_at']);
        });

        Schema::create('task_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('words');
            $table->timestampTz('created_at');
            $table->index(['task_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_notes');
        Schema::dropIfExists('tasks');
    }
};
