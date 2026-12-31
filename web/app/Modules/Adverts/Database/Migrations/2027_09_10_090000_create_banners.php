<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Banners that SRE itself puts on the site. Adverts that local businesses buy stay in their own table.
        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->string('business', 80);
            $table->string('title', 120);
            $table->string('link', 300);
            $table->jsonb('places');
            $table->jsonb('picture')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_on')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestampsTz();
        });

        Schema::create('banner_days', function (Blueprint $table): void {
            $table->foreignId('banner_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['banner_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_days');
        Schema::dropIfExists('banners');
    }
};
