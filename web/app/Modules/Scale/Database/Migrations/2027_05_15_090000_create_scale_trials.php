<?php

declare(strict_types=1);

namespace App\Modules\Scale\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scale_trials', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            // Where it was done. A small test computer says little about the real servers, so the page always shows it.
            $table->string('place', 120);
            $table->unsignedBigInteger('homes')->nullable();
            $table->unsignedInteger('people')->nullable();
            $table->boolean('ok');
            $table->jsonb('results');
            $table->timestampTz('done_at');
            $table->timestampTz('created_at')->nullable();
            $table->index(['kind', 'done_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scale_trials');
    }
};
