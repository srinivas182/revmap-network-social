<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12);
            $table->string('name', 140);
            $table->string('path', 80);
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            // One, both or none. With none only the people who sell the home see it.
            $table->boolean('is_public')->default(false);
            $table->boolean('is_sent')->default(false);
            $table->timestampsTz();
            $table->index(['listing_id', 'id']);
        });

        // Who asked for the papers of a home. One line for each person and home.
        Schema::create('home_paper_asks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('asked_at');
            // The person threw the folder away.
            $table->timestampTz('ended_at')->nullable();
            $table->unique(['listing_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_paper_asks');
        Schema::dropIfExists('home_papers');
    }
};
