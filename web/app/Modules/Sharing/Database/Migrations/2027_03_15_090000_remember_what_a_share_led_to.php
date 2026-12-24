<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which browsers belong to a member, so nobody earns from their own visits.
        Schema::create('share_devices', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('visitor', 64);
            $table->timestampTz('created_at');
            $table->primary(['user_id', 'visitor']);
            $table->index('visitor');
        });

        // What someone did about a home after they opened a shared link: asked, booked, came or bought.
        Schema::create('share_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->string('step', 10);
            // One person, whatever they did: lead:12, visit:40.
            $table->string('person', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('visitor', 64);
            $table->timestampTz('created_at');
            $table->unique(['listing_id', 'person', 'step', 'visitor']);
            $table->index('visitor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_steps');
        Schema::dropIfExists('share_devices');
    }
};
