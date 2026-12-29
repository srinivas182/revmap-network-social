<?php

declare(strict_types=1);

namespace App\Modules\Offers\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What an agent filled in so far. Buyers see nothing of it.
        Schema::create('offer_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('data');
            $table->timestampsTz();
        });
        Schema::table('offer_rounds', function (Blueprint $table): void {
            // treaty, tender or interest
            $table->string('method', 8)->default('treaty');
            // interest, intent or serious
            $table->string('type', 8)->default('intent');
            $table->timestampTz('starts_at')->nullable();
            // People of the agency who look after the offers of this home, and of no other.
            $table->jsonb('helpers')->default('[]');
            // The conveyancer of the seller, locked.
            $table->text('legal')->nullable();
            $table->boolean('has_clock')->default(true);
            $table->boolean('tells')->default(true);
        });
        Schema::table('offers', fn (Blueprint $table) => $table->text('legal')->nullable());
    }

    public function down(): void
    {
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('legal'));
        Schema::table('offer_rounds', fn (Blueprint $table) => $table->dropColumn(['method', 'type', 'starts_at', 'helpers', 'legal', 'has_clock', 'tells']));
        Schema::dropIfExists('offer_plans');
    }
};
