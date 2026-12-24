<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('health_samples', function (Blueprint $table): void {
            $table->id();
            $table->string('status', 10);
            $table->jsonb('checks');
            $table->timestampTz('created_at')->index();
        });

        Schema::create('request_metrics', function (Blueprint $table): void {
            $table->timestampTz('bucket')->primary();
            $table->unsignedBigInteger('requests');
            $table->unsignedBigInteger('errors');
            $table->jsonb('histogram');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_metrics');
        Schema::dropIfExists('health_samples');
    }
};
