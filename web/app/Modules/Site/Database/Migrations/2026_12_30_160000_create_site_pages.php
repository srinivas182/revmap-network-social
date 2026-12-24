<?php

declare(strict_types=1);

namespace App\Modules\Site\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only pages that Admin changed are here. The others show the words that come with the platform.
        Schema::create('site_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->index();
            $table->string('title', 100);
            $table->text('body');
            // Every version is kept, because people agreed to the one of their day.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_pages');
    }
};
