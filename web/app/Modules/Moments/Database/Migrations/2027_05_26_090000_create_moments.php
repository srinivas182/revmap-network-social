<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Something worth a congratulation, told once.
        Schema::create('moments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // sold, bought, brought, leased, listed, open, saves, auction, goal or month
            $table->string('kind', 10);
            // seller, agent, buyer, sharer or manager
            $table->string('part', 10);
            // The same moment has the same key.
            $table->string('key', 60);
            $table->foreignId('listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->jsonb('data')->default('{}');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('shared_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'key']);
            $table->index(['user_id', 'seen_at']);
            $table->index('listing_id');
        });

        // The kinds a member does not want.
        Schema::create('moment_choices', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('off')->default('[]');
            $table->timestampTz('updated_at');
        });

        // The seller says if the full address may be on a card. Without an answer it is the suburb.
        Schema::create('moment_homes', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('may_address');
            $table->foreignId('said_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('said_as', 10);
            $table->timestampTz('said_at');
        });
    }

    public function down(): void
    {
        foreach (['moment_homes', 'moment_choices', 'moments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
