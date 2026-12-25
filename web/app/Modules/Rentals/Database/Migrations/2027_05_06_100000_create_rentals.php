<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One form that a person fills in once. Everything in it is encrypted.
        Schema::create('renters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('form');
            $table->timestampTz('used_at');
            $table->timestampsTz();
        });

        Schema::create('renter_papers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8);
            $table->string('label', 60);
            $table->text('file');
            $table->timestampTz('created_at');
            $table->index(['user_id', 'kind']);
        });

        Schema::create('rental_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // People who want to live there together. The first one starts the group.
            $table->unsignedBigInteger('group_id')->nullable()->index();
            $table->string('code', 8)->nullable()->unique();
            $table->string('status', 9)->default('sent');
            $table->text('form')->nullable();
            $table->text('papers')->nullable();
            $table->date('move_on');
            $table->smallInteger('months');
            $table->smallInteger('people');
            $table->boolean('may_keep')->default(false);
            $table->string('reason', 300)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('wiped_at')->nullable();
            $table->timestampsTz();
            $table->index(['listing_id', 'status']);
        });

        Schema::create('rental_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('rental_applications')->cascadeOnDelete();
            $table->string('kind', 6);
            $table->text('who');
            $table->string('token', 40)->unique();
            $table->text('answers')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('created_at');
        });

        Schema::create('rental_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('rental_applications')->cascadeOnDelete();
            $table->foreignId('by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('step', 10);
            // The renter reads these words, so nothing is kept here that they may not know.
            $table->string('words', 300)->nullable();
            $table->timestampTz('at');
        });
    }

    public function down(): void
    {
        foreach (['rental_steps', 'rental_references', 'rental_applications', 'renter_papers', 'renters'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
