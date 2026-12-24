<?php

declare(strict_types=1);

namespace App\Modules\Leads\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A board belongs to one agency or one person, such as a:12 or u:7:advert.
        Schema::create('lead_stages', function (Blueprint $table): void {
            $table->id();
            $table->string('board', 30);
            $table->string('name', 30);
            // open, won or lost
            $table->string('kind', 5)->default('open');
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
            $table->index(['board', 'position']);
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->string('board', 30);
            $table->foreignId('stage_id')->constrained('lead_stages');
            // home, agent or advert
            $table->string('kind', 10);
            $table->unsignedBigInteger('subject_id')->nullable();
            // What it was about, as the person saw it that day.
            $table->string('about', 200);
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('message')->nullable();
            $table->jsonb('wants')->default('[]');
            // The exact words they agreed to.
            $table->string('agreed', 400);
            $table->unsignedSmallInteger('score')->default(0);
            $table->jsonb('reasons')->default('[]');
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('late_told_at')->nullable();
            $table->timestampTz('remind_at')->nullable();
            $table->string('remind_of', 120)->nullable();
            $table->timestampTz('reminded_at')->nullable();
            // Whole dollars: the job, or the price the home sold for.
            $table->unsignedBigInteger('value')->nullable();
            $table->string('lost_why', 60)->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('moved_at');
            $table->timestampTz('cleared_at')->nullable();
            $table->timestampsTz();
            $table->index(['board', 'stage_id', 'id']);
            $table->index(['kind', 'subject_id']);
            $table->index(['answered_at', 'created_at']);
            $table->index('remind_at');
        });

        Schema::create('lead_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // came, again, note, call, email, moved, given or reminder
            $table->string('kind', 10);
            $table->text('words')->nullable();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        foreach (['lead_events', 'leads', 'lead_stages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
