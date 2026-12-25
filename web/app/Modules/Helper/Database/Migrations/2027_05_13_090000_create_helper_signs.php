<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a person put away for now, and what they were told already.
        Schema::create('helper_signs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 120);
            $table->timestampTz('hidden_until')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->unique(['user_id', 'key']);
        });

        Schema::create('helper_votes', function (Blueprint $table): void {
            $table->id();
            $table->string('topic', 60);
            $table->string('role', 20);
            $table->boolean('helped');
            $table->boolean('by_ai');
            $table->timestampTz('created_at');
            $table->index(['topic', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('helper_votes');
        Schema::dropIfExists('helper_signs');
    }
};
