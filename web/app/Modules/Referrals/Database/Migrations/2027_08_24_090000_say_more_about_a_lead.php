<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table): void {
            // The kind of property, the budget or the value, and when.
            $table->jsonb('details')->nullable();
            // The home that a buyer or a tenant wants, and the words that people read about it.
            $table->unsignedBigInteger('home_id')->nullable();
            $table->string('home_words', 200)->nullable();
            // The agent that the sender would like. For a seller and an investor SRE decides.
            $table->foreignId('wish_id')->nullable()->constrained('users')->nullOnDelete();
            // The person typed the code that came on their own mobile.
            $table->timestampTz('proved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('wish_id');
            $table->dropColumn(['details', 'home_id', 'home_words', 'proved_at']);
        });
    }
};
