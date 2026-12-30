<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Money can leave in more than one way: a file for the bank of SRE, or Stripe. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_profiles', function (Blueprint $table): void {
            $table->string('way', 10)->default('bank');
            $table->string('stripe_id', 60)->nullable()->unique();
            $table->timestampTz('stripe_at')->nullable();
            $table->string('stripe_note', 300)->nullable();
        });

        Schema::table('withdrawals', function (Blueprint $table): void {
            $table->string('way', 10)->default('bank');
            $table->string('payout_id', 80)->nullable()->unique();
            // Counts each clear no, so the next try is a new question and not the old answer.
            $table->unsignedSmallInteger('tries')->default(0);
        });

        Schema::table('payout_batches', function (Blueprint $table): void {
            $table->string('way', 10)->default('bank');
            $table->unsignedSmallInteger('files')->default(0);
            $table->timestampTz('file_at')->nullable();
            $table->unsignedBigInteger('file_by')->nullable();
            $table->string('receipt', 60)->nullable();
            $table->unsignedBigInteger('paid_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tax_profiles', fn (Blueprint $table) => $table->dropColumn(['way', 'stripe_id', 'stripe_at', 'stripe_note']));
        Schema::table('withdrawals', fn (Blueprint $table) => $table->dropColumn(['way', 'payout_id', 'tries']));
        Schema::table('payout_batches', fn (Blueprint $table) => $table->dropColumn(['way', 'files', 'file_at', 'file_by', 'receipt', 'paid_by']));
    }
};
