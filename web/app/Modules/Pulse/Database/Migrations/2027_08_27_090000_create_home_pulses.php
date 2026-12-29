<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What people did on the page of a home, counted by the hour. Visitors who are not signed in are one row together.
        Schema::create('home_pulses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('way', 12)->default('');
            $table->date('day');
            $table->unsignedSmallInteger('hour');
            $table->unsignedInteger('times')->default(1);
            $table->index(['listing_id', 'day']);
            $table->index('user_id');
        });
        DB::statement('create unique index home_pulses_once on home_pulses (listing_id, user_id, kind, way, day, hour) nulls not distinct');
    }

    public function down(): void
    {
        Schema::dropIfExists('home_pulses');
    }
};
