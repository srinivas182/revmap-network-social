<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('threads', function (Blueprint $table): void {
            $table->id();
            // chat: a person and an agent or a business. support: a person and SRE.
            $table->string('kind', 7);
            $table->string('about', 200);
            // home, agent or advert; for support, what it is about.
            $table->string('topic', 20);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable()->unique();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->string('name', 80);
            // Someone without an account. They answer from a private page, or by email.
            $table->string('guest_email', 190)->nullable();
            $table->timestampTz('guest_due_at')->nullable();
            $table->unsignedBigInteger('guest_sent_to')->default(0);
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            // Since when the person waits for an answer. Null when nobody waits.
            $table->timestampTz('waits_since')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->unsignedInteger('first_answer')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->boolean('is_blocked')->default(false);
            $table->boolean('helped')->nullable();
            $table->unsignedBigInteger('last_id')->default(0);
            $table->string('last_side', 7)->nullable();
            $table->string('last_words', 160)->nullable();
            $table->timestampTz('last_at');
            $table->timestampsTz();
            $table->index(['agency_id', 'last_at']);
            $table->index(['kind', 'closed_at', 'due_at']);
            $table->index('guest_due_at');
            $table->index('guest_email');
        });

        Schema::create('thread_people', function (Blueprint $table): void {
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // asker or agent
            $table->string('side', 7);
            $table->unsignedBigInteger('read_to')->default(0);
            $table->primary(['thread_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('thread_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // asker, agent, support, event, or note, which only SRE sees
            $table->string('side', 7);
            $table->text('words')->nullable();
            $table->unsignedBigInteger('home_id')->nullable();
            // Made by the page that sends it, so a second try is not a second message.
            $table->string('key', 80);
            $table->boolean('by_email')->default(false);
            $table->timestampTz('removed_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['thread_id', 'key']);
            $table->index(['thread_id', 'id']);
        });

        Schema::create('thread_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('thread_messages')->cascadeOnDelete();
            $table->string('path', 80);
            $table->string('name', 140);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
        });

        Schema::create('thread_blocks', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->primary(['user_id', 'blocked_id']);
        });

        // SRE stopped this person from writing to others.
        Schema::create('thread_stops', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at');
        });

        Schema::create('thread_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('thread_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('why', 20);
            $table->string('words', 500)->nullable();
            $table->string('decision', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['message_id', 'user_id']);
        });

        Schema::create('saved_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('agency_id')->nullable()->index();
            $table->string('title', 60);
            $table->text('words');
            $table->unsignedInteger('used')->default(0);
            $table->timestampsTz();
        });

        Schema::create('help_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 90)->unique();
            $table->string('topic', 20);
            $table->string('title', 100);
            $table->text('body');
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('yes')->default(0);
            $table->unsignedInteger('no')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();
        });

        DB::statement("alter table help_articles add column words tsvector generated always as (setweight(to_tsvector('english', title), 'A') || setweight(to_tsvector('english', body), 'B')) stored");
        DB::statement('create index help_articles_words on help_articles using gin (words)');

        foreach (require __DIR__.'/../help.php' as [$topic, $title, $body]) {
            DB::table('help_articles')->insert(['slug' => Str::slug($title), 'topic' => $topic, 'title' => $title, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['help_articles', 'saved_replies', 'thread_reports', 'thread_stops', 'thread_blocks', 'thread_files', 'thread_messages', 'thread_people', 'threads'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
