<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('share_links', function (Blueprint $table): void {
            $table->id();
            $table->char('token', 10)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The page on our own site, such as /property/12-sample-street-lara-vic-3212-481
            $table->string('path', 250);
            $table->string('title', 160);
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'path']);
        });

        Schema::create('share_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('link_id')->constrained('share_links')->cascadeOnDelete();
            // A random number in the visitor's browser, changed into another number. It cannot be turned back into a person.
            $table->char('visitor', 64);
            $table->date('day');
            $table->timestampTz('created_at');
            // The same person on the same day counts once.
            $table->unique(['link_id', 'visitor', 'day']);
            $table->index(['day', 'link_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_visits');
        Schema::dropIfExists('share_links');
    }
};
