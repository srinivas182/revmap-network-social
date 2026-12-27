<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One room for each community group that wants one.
        Schema::create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_open')->default(true);
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            // Only the managers write, such as for news.
            $table->boolean('only_managers')->default(false);
            $table->unsignedBigInteger('pinned_id')->nullable();
            $table->unsignedBigInteger('last_id')->default(0);
            // SRE closed it. Then the group cannot open it again.
            $table->timestampTz('shut_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('room_people', function (Blueprint $table): void {
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('joined_at');
            $table->unsignedBigInteger('read_to')->default(0);
            // They want no signs from this room.
            $table->boolean('is_silent')->default(false);
            // A manager asked them to wait before they write again.
            $table->timestampTz('quiet_until')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->primary(['room_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('room_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('words');
            $table->unsignedBigInteger('home_id')->nullable();
            $table->string('key', 60);
            $table->timestampTz('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['room_id', 'user_id', 'key']);
            $table->index(['room_id', 'id']);
        });
        Schema::create('room_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('room_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('why', 20);
            $table->string('decision', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['message_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['room_reports', 'room_messages', 'room_people', 'rooms'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
