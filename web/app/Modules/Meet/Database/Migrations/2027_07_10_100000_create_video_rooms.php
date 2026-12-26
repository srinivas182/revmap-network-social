<?php

declare(strict_types=1);

namespace App\Modules\Meet\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The room that someone always uses, such as their own Google Meet.
        Schema::create('meet_links', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('link', 300);
            $table->timestampsTz();
        });

        Schema::create('meet_rooms', function (Blueprint $table): void {
            $table->id();
            // One for each booking, such as call.12
            $table->string('key', 60)->unique();
            $table->string('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('about', 200);
            $table->string('guest', 80)->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('zone', 40);
            $table->boolean('is_on')->default(true);
            // own, google-meet or zoom. Empty until the room is made.
            $table->string('service', 20)->nullable();
            $table->text('link')->nullable();
            $table->string('host', 190)->nullable();
            $table->string('outside_id', 100)->nullable();
            $table->timestampTz('guest_at')->nullable();
            $table->timestampTz('host_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meet_rooms');
        Schema::dropIfExists('meet_links');
    }
};
