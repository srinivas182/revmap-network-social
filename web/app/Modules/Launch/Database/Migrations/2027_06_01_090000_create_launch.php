<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a person says is done. The rest is counted.
        Schema::create('launch_ticks', function (Blueprint $table): void {
            $table->string('key', 30)->primary();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->timestampTz('done_at');
        });

        // Each time the move was practised or done.
        Schema::create('launch_moves', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_real');
            $table->boolean('ok');
            $table->jsonb('counts');
            $table->jsonb('problems');
            $table->jsonb('samples');
            $table->timestampTz('created_at');
        });

        // What came from the old site. A second run finds it here and does nothing twice.
        Schema::create('moved', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedBigInteger('old_id');
            $table->unsignedBigInteger('new_id');
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['kind', 'old_id']);
            $table->index(['kind', 'new_id']);
        });

        Schema::create('old_links', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 300)->unique();
            $table->string('kind', 10);
            $table->unsignedBigInteger('target_id')->nullable();
            // Where to go when the home is not on the site: a search in its suburb.
            $table->string('place', 120)->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->timestampTz('used_at')->nullable();
        });

        Schema::create('pilot_agencies', function (Blueprint $table): void {
            $table->foreignId('agency_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->foreignId('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('agreed_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('created_at');
        });

        // One answer for each person on each day: how was it?
        Schema::create('pilot_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedTinyInteger('mood');
            $table->string('words', 1000)->nullable();
            $table->string('answer', 1000)->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'day']);
            $table->index(['agency_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['pilot_days', 'pilot_agencies', 'old_links', 'moved', 'launch_moves', 'launch_ticks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
