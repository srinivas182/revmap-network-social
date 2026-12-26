<?php

declare(strict_types=1);

namespace App\Modules\Reviews\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Proof that a person dealt with an agent. Without one, nobody can write a review.
        Schema::create('review_asks', function (Blueprint $table): void {
            $table->id();
            $table->char('token', 40)->unique();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('email', 190)->nullable();
            $table->string('name', 80)->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            // visited, rented, bought, let or sold
            $table->string('how', 10);
            // The agent asked for it, so the review says so.
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            // The day of our email. Empty: we do not write to them.
            $table->date('send_on')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('stopped_at')->nullable();
            $table->timestampTz('happened_at');
            $table->timestampsTz();
            $table->unique(['agent_id', 'person_id']);
            $table->unique(['agent_id', 'email']);
            $table->index('send_on');
        });

        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ask_id')->nullable()->unique()->constrained('review_asks')->nullOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('how', 10);
            $table->boolean('is_invited')->default(false);
            // A first name and one letter, such as Bella B.
            $table->string('name', 60);
            $table->string('suburb', 80)->nullable();
            $table->unsignedTinyInteger('stars');
            $table->jsonb('good')->default('[]');
            $table->boolean('again')->nullable();
            $table->text('words')->nullable();
            // live, waiting for SRE, or off
            $table->string('status', 10);
            $table->string('why', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('reply')->nullable();
            $table->timestampTz('replied_at')->nullable();
            $table->boolean('reply_waits')->default(false);
            $table->timestampTz('changed_at')->nullable();
            $table->timestampsTz();
            $table->index(['agent_id', 'status', 'id']);
            $table->index('person_id');
        });
        DB::statement('alter table reviews add constraint reviews_stars check (stars between 1 and 5)');

        Schema::create('review_complaints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('by_agent')->default(false);
            $table->string('reason', 20);
            $table->string('words', 600)->nullable();
            // open, kept or off
            $table->string('status', 5)->default('open');
            $table->string('answer', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['review_complaints', 'reviews', 'review_asks']);
    }
};
