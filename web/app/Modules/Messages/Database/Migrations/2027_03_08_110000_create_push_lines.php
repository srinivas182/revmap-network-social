<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One line for each phone that may be told.
        Schema::create('push_lines', function (Blueprint $table): void {
            $table->char('device_id', 26)->primary();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('token', 200)->unique();
            $table->timestampsTz();
        });

        Schema::table('alert_choices', fn (Blueprint $table) => $table->jsonb('push')->default('{}'));
        Schema::table('alerts', fn (Blueprint $table) => $table->timestampTz('push_at')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('alerts', fn (Blueprint $table) => $table->dropColumn('push_at'));
        Schema::table('alert_choices', fn (Blueprint $table) => $table->dropColumn('push'));
        Schema::dropIfExists('push_lines');
    }
};
