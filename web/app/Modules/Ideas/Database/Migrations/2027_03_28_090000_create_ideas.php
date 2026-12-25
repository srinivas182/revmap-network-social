<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ideas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->string('role', 20);
            // idea, issue or security
            $table->string('kind', 8);
            $table->string('title', 120);
            $table->text('words');
            $table->string('page', 250)->nullable();
            $table->string('device', 80)->nullable();
            $table->jsonb('picture')->nullable();
            $table->string('step', 8)->default('new');
            $table->timestampTz('stepped_at');
            // The first report of the same thing. Empty for the first one itself.
            $table->foreignId('first_id')->nullable()->constrained('ideas')->nullOnDelete();
            // What AI thinks is the same. A person decides.
            $table->unsignedBigInteger('like_id')->nullable();
            $table->string('answer', 600)->nullable();
            $table->string('size', 6)->nullable();
            $table->date('live_on')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
            $table->index(['step', 'created_at']);
        });

        Schema::create('idea_thanks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('idea_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('token', 10)->unique();
            $table->unsignedInteger('credits')->default(0);
            $table->string('message', 300);
            $table->date('live_on');
            // ask, yes or no. Nobody is on the wall before they say yes.
            $table->string('wall', 3)->default('ask');
            $table->string('name', 80)->nullable();
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('created_at');
            // Thanked once for one thing, whatever happens.
            $table->unique(['idea_id', 'user_id']);
            $table->index(['user_id', 'seen_at']);
            $table->index(['wall', 'live_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idea_thanks');
        Schema::dropIfExists('ideas');
    }
};
