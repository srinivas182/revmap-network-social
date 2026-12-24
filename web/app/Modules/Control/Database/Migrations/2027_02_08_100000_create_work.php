<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One line for each thing that waits, so it always has an owner and a time.
        Schema::create('work_items', function (Blueprint $table): void {
            $table->string('key', 60)->primary();
            $table->string('area', 20);
            $table->string('kind', 40);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('since');
            $table->timestampTz('due_at');
            // How often the owner heard that it is late.
            $table->unsignedSmallInteger('told')->default(0);
            $table->timestampTz('done_at')->nullable();
            $table->index(['done_at', 'due_at']);
            $table->index('owner_id');
        });

        Schema::create('sensitive_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 40);
            $table->string('area', 20);
            $table->jsonb('data');
            $table->string('title', 160);
            $table->string('detail', 400);
            $table->string('reason', 300);
            $table->foreignId('asked_by')->constrained('users');
            // waiting, done, refused, taken-back or ended
            $table->string('status', 10)->default('waiting');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('answer', 300)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensitive_changes');
        Schema::dropIfExists('work_items');
    }
};
