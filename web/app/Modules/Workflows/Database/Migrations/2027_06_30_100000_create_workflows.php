<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            // No foreign key: an agency can go while the row of its owner waits to be cleared.
            $table->unsignedBigInteger('agency_id')->nullable()->index();
            $table->string('name', 80);
            $table->string('trigger', 30)->index();
            // For everyone in the agency, not only for the owner.
            $table->boolean('is_team')->default(false);
            $table->jsonb('checks');
            $table->jsonb('steps');
            $table->jsonb('clock')->nullable();
            $table->boolean('is_on')->default(false);
            $table->string('why_off', 200)->nullable();
            $table->timestampTz('turned_on_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('workflow_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            // The same news starts the same workflow once.
            $table->string('source', 190);
            // Whom the news was for, such as the agent who got the lead.
            $table->unsignedBigInteger('about_id')->nullable();
            $table->jsonb('facts');
            $table->unsignedSmallInteger('at_step')->default(0);
            $table->string('status', 10)->default('ready');
            $table->timestampTz('due_at')->nullable();
            $table->jsonb('log');
            $table->unsignedSmallInteger('done')->default(0);
            $table->unsignedSmallInteger('saved')->default(0);
            $table->timestampTz('created_at')->index();
            $table->timestampTz('finished_at')->nullable();
            $table->unique(['workflow_id', 'source']);
            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_runs');
        Schema::dropIfExists('workflows');
    }
};
