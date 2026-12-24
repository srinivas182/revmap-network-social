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
        Schema::table('adverts', function (Blueprint $table): void {
            // The place is kept while the person pays.
            $table->timestampTz('held_until')->nullable();
            $table->string('reason', 300)->nullable();
            $table->unsignedSmallInteger('months')->default(1);
            $table->timestampTz('reminded_at')->nullable();
            $table->index('user_id');
        });

        // People who want a full spot, in the order they asked.
        Schema::create('advert_waits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('postcode', 4);
            $table->unsignedSmallInteger('spot');
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'postcode', 'spot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advert_waits');
        Schema::table('adverts', function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->dropColumn(['held_until', 'reason', 'months', 'reminded_at']);
        });
    }
};
