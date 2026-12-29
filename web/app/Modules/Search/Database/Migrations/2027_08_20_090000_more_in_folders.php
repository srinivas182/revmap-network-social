<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A folder gets notes, documents, and people who may see, add or manage, for as long as the owner wants. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_folders', function (Blueprint $table): void {
            $table->string('about', 200)->nullable();
            // Only the owner sees it now. The others come back when it opens again.
            $table->boolean('is_paused')->default(false);
            $table->timestampTz('shared_until')->nullable();
        });

        Schema::table('saved_folder_people', function (Blueprint $table): void {
            // view, add or manage. Whoever came by the link before could add, so that stays.
            $table->string('level', 6)->default('add');
            $table->string('kin', 12)->nullable();
            $table->timestampTz('ends_at')->nullable();
        });

        Schema::create('saved_folder_invites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folder_id')->constrained('saved_folders')->cascadeOnDelete();
            $table->foreignId('by_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 190);
            $table->string('level', 6);
            $table->string('kin', 12)->nullable();
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
            $table->unique(['folder_id', 'email']);
            $table->index(['by_id', 'created_at']);
        });

        Schema::create('saved_folder_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folder_id')->constrained('saved_folders')->cascadeOnDelete();
            // Empty when it is about the folder as a whole.
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestampsTz();
            $table->index(['folder_id', 'id']);
        });

        Schema::create('saved_folder_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folder_id')->constrained('saved_folders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path', 80);
            $table->string('name', 140);
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->string('tag', 12);
            $table->boolean('is_shared')->default(false);
            $table->timestampTz('created_at');
            $table->index(['folder_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['saved_folder_files', 'saved_folder_notes', 'saved_folder_invites'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('saved_folder_people', fn (Blueprint $table) => $table->dropColumn(['level', 'kin', 'ends_at']));
        Schema::table('saved_folders', fn (Blueprint $table) => $table->dropColumn(['about', 'is_paused', 'shared_until']));
    }
};
