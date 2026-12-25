<?php

declare(strict_types=1);

namespace App\Modules\Regions\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('state', 3);
            $table->jsonb('postcodes');
            $table->jsonb('goals');
            // What people did and nobody can count: a training, a call, a talk with the paper.
            $table->jsonb('ticks')->default('{}');
            $table->date('opens_on')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};
