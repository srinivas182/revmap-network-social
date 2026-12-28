<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hundredths of a percent. Together they are 100%. */
    private const START = [4000, 2000, 1200, 800, 600, 500, 500, 400];

    public function up(): void
    {
        // What the agent said yes to: hundredths of a percent of the sold price.
        Schema::table('referrals', fn (Blueprint $table) => $table->unsignedSmallInteger('rate')->nullable());

        Schema::create('bonus_levels', function (Blueprint $table): void {
            $table->unsignedSmallInteger('level')->primary();
            $table->unsignedSmallInteger('share');
        });
        DB::table('bonus_levels')->insert(array_map(fn (int $share, int $at): array => ['level' => $at + 1, 'share' => $share], self::START, array_keys(self::START)));

        Schema::create('seller_bonuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referral_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->unsignedSmallInteger('rate');
            // Cents with GST, as on the invoice.
            $table->unsignedBigInteger('amount');
            // Cents without GST and without what went back: this is divided.
            $table->unsignedBigInteger('divided')->default(0);
            $table->unsignedBigInteger('bill_id')->nullable()->index();
            // waiting (no invoice yet), billed, paid or cancelled
            $table->string('status', 10)->default('waiting');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'ready_at']);
        });

        Schema::create('seller_bonus_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seller_bonus_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('level');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('share');
            $table->unsignedBigInteger('cents')->default(0);
            $table->unique(['seller_bonus_id', 'level']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        foreach (['seller_bonus_parts', 'seller_bonuses', 'bonus_levels'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('referrals', fn (Blueprint $table) => $table->dropColumn('rate'));
    }
};
