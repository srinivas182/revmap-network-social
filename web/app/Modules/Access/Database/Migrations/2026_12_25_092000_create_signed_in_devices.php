<?php

declare(strict_types=1);

namespace App\Modules\Access\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signed_in_devices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->ipAddress()->nullable();
            $table->timestampTz('last_seen_at');
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signed_in_devices');
    }
};
