<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('status', 10)->index();
            $table->jsonb('disks');
            $table->unsignedBigInteger('size')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->jsonb('row_counts')->nullable();
            $table->string('error', 300)->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->boolean('verify_ok')->nullable();
            $table->string('verify_message', 300)->nullable();
            $table->unsignedInteger('verify_seconds')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
