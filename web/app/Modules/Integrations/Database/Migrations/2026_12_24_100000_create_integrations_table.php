<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table): void {
            $table->string('service', 40)->primary();
            $table->text('credentials');
            $table->boolean('is_on')->default(false);
            $table->boolean('test_ok')->nullable();
            $table->string('test_message', 300)->nullable();
            $table->timestampTz('tested_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations');
    }
};
