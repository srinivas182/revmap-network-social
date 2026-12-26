<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // People who want one email when we open where they are.
        Schema::create('region_waiting', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120);
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->char('postcode', 4);
            // buy, sell or agent
            $table->string('what', 6);
            $table->text('email');
            $table->char('person', 64);
            $table->char('token', 40)->unique();
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['person', 'slug']);
            $table->index(['told_at', 'postcode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('region_waiting');
    }
};
