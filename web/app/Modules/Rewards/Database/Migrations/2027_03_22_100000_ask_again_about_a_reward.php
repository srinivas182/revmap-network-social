<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table): void {
            // The member does not agree with a no.
            $table->string('asked_words', 500)->nullable();
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('asked_done_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rewards', fn (Blueprint $table) => $table->dropColumn(['asked_words', 'asked_at', 'asked_done_at']));
    }
};
