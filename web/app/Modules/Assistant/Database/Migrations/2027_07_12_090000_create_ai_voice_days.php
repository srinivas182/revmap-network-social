<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only how much. Never who, never the sound and never the words.
        Schema::create('ai_voice_days', function (Blueprint $table): void {
            $table->date('day')->primary();
            $table->unsignedInteger('uses')->default(0);
            $table->unsignedInteger('seconds')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_voice_days');
    }
};
