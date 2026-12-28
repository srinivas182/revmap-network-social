<?php

declare(strict_types=1);

namespace App\Modules\Places\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 200);
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('got')->default(0);
            $table->string('states', 40);
            // sending, reading, done or failed
            $table->string('status', 10)->default('sending')->index();
            $table->string('note', 400)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('place_files');
    }
};
