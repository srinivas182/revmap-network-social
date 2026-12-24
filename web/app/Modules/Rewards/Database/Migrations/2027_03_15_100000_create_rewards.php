<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A rule never changes once it was live. A change is a new version, so what was earned keeps its own rule.
        Schema::create('reward_rules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('series')->nullable()->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('name', 60);
            // listing, advert or credits
            $table->string('kind', 10);
            // whole, fee or social: which part of the money
            $table->string('part', 10);
            $table->jsonb('terms');
            // draft, live or ended
            $table->string('status', 10)->default('draft');
            $table->string('note', 200)->nullable();
            $table->timestampTz('tried_at')->nullable();
            $table->timestampTz('live_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'kind']);
        });

        // Money that came in, without GST. Every cent of it is in the rewards below.
        Schema::create('reward_sources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bill_id')->index();
            $table->unsignedBigInteger('line_id');
            $table->foreignId('rule_id')->constrained('reward_rules');
            $table->string('kind', 10);
            $table->unsignedBigInteger('subject_id')->nullable()->index();
            $table->string('about', 200);
            $table->unsignedBigInteger('payer_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('back')->default(0);
            $table->boolean('is_disputed')->default(false);
            $table->timestampTz('paid_at');
            $table->timestampsTz();
            $table->unique(['line_id', 'rule_id']);
        });

        Schema::create('rewards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_id')->constrained('reward_sources')->cascadeOnDelete();
            // The part for sharers is divided later. Its parts point to it.
            $table->foreignId('parent_id')->nullable()->constrained('rewards')->cascadeOnDelete();
            // sre, introducer, second, third or sharer
            $table->string('who', 12);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('share');
            $table->unsignedInteger('amount');
            $table->unsignedInteger('back')->default(0);
            // waiting, check, ready, cancelled, kept or divided
            $table->string('status', 10);
            $table->string('before', 10)->nullable();
            $table->jsonb('why')->default('[]');
            $table->jsonb('flags')->default('[]');
            $table->timestampTz('ready_on')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'status']);
            $table->index(['status', 'ready_on']);
        });

        // When a home was sold, let or taken off.
        Schema::create('reward_homes', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->primary();
            $table->boolean('is_sold');
            $table->timestampTz('ended_at');
        });
    }

    public function down(): void
    {
        foreach (['reward_homes', 'rewards', 'reward_sources', 'reward_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
