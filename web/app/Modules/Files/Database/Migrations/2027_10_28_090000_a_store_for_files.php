<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_states', function (Blueprint $table): void {
            $table->string('disk', 20)->primary();
            $table->unsignedInteger('files')->default(0);
            $table->unsignedInteger('copied')->default(0);
            $table->unsignedInteger('freed')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->string('wants', 10)->nullable();
            $table->string('wrong', 300)->nullable();
            $table->timestampTz('looked_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('store_goodbyes', function (Blueprint $table): void {
            $table->id();
            $table->string('disk', 20);
            $table->string('path', 500);
            $table->boolean('is_folder')->default(false);
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_goodbyes');
        Schema::dropIfExists('store_states');
    }
};
