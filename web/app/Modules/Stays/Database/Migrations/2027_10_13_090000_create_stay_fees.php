<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A better place in the list, until this day. After that the home stands as every other one.
        Schema::table('stays', function (Blueprint $table): void {
            $table->date('featured_until')->nullable();
            $table->date('boosted_until')->nullable();
            $table->unsignedInteger('boost')->default(0);
        });

        // The fixed fee of one home. SRE takes nothing of a booking.
        Schema::create('stay_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->unique()->constrained()->cascadeOnDelete();
            // free, active, late, unpaid, paused or over
            $table->string('status', 10);
            $table->string('cycle', 5)->default('month');
            $table->date('until');
            // Days that were paid and not used when the owner paused the home.
            $table->unsignedSmallInteger('kept')->default(0);
            $table->boolean('stops')->default(false);
            $table->date('tried_on')->nullable();
            $table->unsignedSmallInteger('told')->nullable();
            $table->unsignedBigInteger('card_of')->nullable();
            $table->timestamps();
            $table->index(['status', 'until']);
        });

        Schema::create('stay_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // month, year, boost or feature
            $table->string('what', 10);
            $table->unsignedInteger('cents');
            $table->string('status', 10)->default('open');
            $table->date('ends')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['stay_id', 'status']);
        });

        // A home has its free month once, also when it is taken away and added again.
        Schema::create('stay_free_months', function (Blueprint $table): void {
            $table->string('home', 64)->primary();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('stay_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('bill_id')->unique();
            $table->unsignedInteger('divided')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('ready_at')->nullable()->index();
        });

        Schema::create('stay_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('level');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('share');
            $table->unsignedInteger('cents')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['stay_parts', 'stay_payments', 'stay_free_months', 'stay_orders', 'stay_plans'] as $one) {
            Schema::dropIfExists($one);
        }

        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn(['featured_until', 'boosted_until', 'boost']));
    }
};
