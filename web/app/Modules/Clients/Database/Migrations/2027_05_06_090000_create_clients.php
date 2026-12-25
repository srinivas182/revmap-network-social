<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_briefs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 190);
            $table->string('phone', 20)->nullable();
            $table->string('status', 8)->default('new');
            $table->jsonb('wish');
            $table->string('words', 1000)->nullable();
            $table->string('token', 40)->unique();
            $table->timestampTz('joined_at')->nullable();
            // The agent's own agreement: SRE keeps the paper and the yes, and writes no contract.
            $table->text('paper')->nullable();
            $table->char('paper_mark', 64)->nullable();
            $table->date('paper_until')->nullable();
            $table->jsonb('agreed')->nullable();
            $table->timestampTz('looked_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['agent_id', 'status']);
            $table->index('user_id');
        });

        Schema::create('client_homes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brief_id')->constrained('client_briefs')->cascadeOnDelete();
            $table->unsignedBigInteger('listing_id')->nullable();
            // A home that is not on Social Real Estate, as the agent typed it.
            $table->jsonb('other')->nullable();
            $table->string('note', 1000)->nullable();
            $table->string('answer', 5)->nullable();
            $table->string('reply', 500)->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['brief_id', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_homes');
        Schema::dropIfExists('client_briefs');
    }
};
