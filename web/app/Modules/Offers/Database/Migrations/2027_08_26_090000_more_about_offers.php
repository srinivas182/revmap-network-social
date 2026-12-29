<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who sees what, when the countdown starts, its label, and what else the agent chose.
        Schema::table('offer_rounds', fn (Blueprint $table) => $table->jsonb('options')->nullable());

        Schema::table('offers', function (Blueprint $table): void {
            // Who buys, the loan, the broker and the special wishes. Encrypted, and gone with the account. The record keeps only numbers.
            $table->text('details')->nullable();
            // Where the agent is with it: received, progressed, incomplete or declined.
            $table->string('progress', 12)->default('received');
            $table->string('progress_words', 300)->nullable();
        });

        // A deposit in dollars. Empty: the percentage counts.
        Schema::table('offer_versions', fn (Blueprint $table) => $table->unsignedBigInteger('deposit_cents')->nullable());

        // What a buyer typed and did not send yet.
        Schema::create('offer_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('round_id')->constrained('offer_rounds')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('data');
            $table->timestampsTz();
            $table->unique(['round_id', 'user_id']);
        });

        // A plan that was chosen for one home. While it runs, the home can take offers.
        Schema::create('offer_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('name', 60);
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->unsignedInteger('cents')->default(0);
            $table->timestampTz('ends_at');
            $table->timestampsTz();
            $table->unique(['bill_id', 'listing_id']);
            $table->index(['listing_id', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_passes');
        Schema::dropIfExists('offer_drafts');
        Schema::table('offer_versions', fn (Blueprint $table) => $table->dropColumn('deposit_cents'));
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['details', 'progress', 'progress_words']));
        Schema::table('offer_rounds', fn (Blueprint $table) => $table->dropColumn('options'));
    }
};
