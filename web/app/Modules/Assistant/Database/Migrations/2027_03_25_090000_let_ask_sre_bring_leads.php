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
        Schema::table('ai_answers', function (Blueprint $table): void {
            // One conversation in one tab. A random number, not a person.
            $table->string('chat', 40)->nullable();
            // Where they were: home, agent, link or site
            $table->string('source', 6)->default('site');
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('link_id')->nullable();
            $table->foreignId('link_user_id')->nullable()->constrained('users')->nullOnDelete();
            // The answer came from general knowledge, not from our pages.
            $table->boolean('is_general')->default(false);
            // The agent could answer this once for everyone.
            $table->boolean('is_gap')->default(false);
            $table->boolean('visit')->default(false);
            $table->index(['agent_id', 'created_at']);
            $table->index(['link_user_id', 'created_at']);
            $table->index('chat');
        });

        Schema::create('assistant_hours', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('is_on')->default(true);
            $table->jsonb('days');
            $table->string('state', 3)->default('VIC');
            $table->timestampsTz();
        });

        Schema::create('assistant_calls', function (Blueprint $table): void {
            $table->id();
            $table->char('token', 40)->unique();
            // home, agent or sre
            $table->string('kind', 5);
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->unsignedBigInteger('home_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('caller', 160);
            $table->string('about', 200);
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('agreed', 400);
            $table->string('chat', 40)->nullable();
            $table->string('source', 6)->default('site');
            $table->unsignedBigInteger('link_id')->nullable();
            $table->foreignId('link_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('zone', 40);
            $table->string('status', 10)->default('booked');
            $table->string('reason', 300)->nullable();
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampsTz();
            $table->index(['agent_id', 'starts_at']);
            $table->index(['agency_id', 'starts_at']);
            $table->index(['link_user_id', 'created_at']);
            $table->index(['status', 'starts_at']);
        });
        // Two people can never book the same agent at the same time.
        DB::statement("create unique index assistant_calls_one_at_a_time on assistant_calls (agent_id, starts_at) where status = 'booked'");

        Schema::create('assistant_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('home_id')->nullable();
            $table->string('question', 500);
            $table->string('answer', 600);
            $table->timestampsTz();
            $table->index('home_id');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        foreach (['assistant_replies', 'assistant_calls', 'assistant_hours'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('ai_answers', fn (Blueprint $table) => $table->dropColumn(['chat', 'source', 'agent_id', 'link_id', 'link_user_id', 'is_general', 'is_gap', 'visit']));
    }
};
