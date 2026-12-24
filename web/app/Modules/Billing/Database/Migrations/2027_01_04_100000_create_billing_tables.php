<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** All money is in cents and includes GST. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            // listing, credits or advert
            $table->string('kind', 10);
            $table->string('name', 60);
            $table->string('summary', 160)->nullable();
            $table->jsonb('points')->default('[]');
            // How it is charged and what it gives. See Rule.
            $table->jsonb('rule')->default('{}');
            $table->unsignedSmallInteger('position')->default(10);
            $table->boolean('is_on')->default(false);
            $table->timestampsTz();
        });

        // A price is never changed. A new one starts on its own day, and old bills keep the old one.
        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->jsonb('rows');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at');
            $table->index(['product_id', 'starts_on']);
        });

        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->unsignedSmallInteger('percent')->nullable();
            // In cents, off the first payment.
            $table->unsignedInteger('amount')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('most')->nullable();
            $table->boolean('is_on')->default(true);
            $table->timestampsTz();
        });

        // Who pays: an agency, or one person.
        Schema::create('payers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 200);
            $table->char('abn', 11)->nullable();
            $table->string('stripe_customer', 60)->nullable();
            // The saved card or bank account: its Stripe number, kind and last digits. Never the full number.
            $table->jsonb('method')->nullable();
            $table->string('xero_contact', 40)->nullable();
            $table->timestampsTz();
        });

        Schema::create('bills', function (Blueprint $table): void {
            $table->id();
            // Given when it is sent or paid, so an order nobody finished leaves no gap.
            $table->string('number', 20)->nullable()->unique();
            $table->foreignId('payer_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained();
            $table->unsignedInteger('discount')->default(0);
            // cart, open, moving (the bank is working on it), late, paid or cancelled
            $table->string('status', 10)->default('cart');
            $table->string('kind', 10);
            $table->unsignedInteger('total');
            $table->unsignedInteger('gst');
            $table->unsignedInteger('refunded')->default(0);
            // Names and ABNs as they were on the day.
            $table->jsonb('seller')->nullable();
            $table->jsonb('buyer')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('due_on')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('try_at')->nullable();
            $table->string('problem', 200)->nullable();
            $table->string('session', 100)->nullable();
            $table->string('intent', 60)->nullable()->unique();
            $table->string('paid_with', 60)->nullable();
            $table->string('xero_id', 40)->nullable();
            $table->timestampTz('xero_paid_at')->nullable();
            $table->string('xero_problem', 200)->nullable();
            $table->timestampsTz();
            $table->index(['payer_id', 'status']);
            $table->index(['status', 'try_at']);
            $table->index('paid_at');
        });

        Schema::create('bill_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained();
            // What it is for, such as listing 12 or advert 7.
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('words', 250);
            $table->unsignedInteger('amount');
            // The whole fee, when this line is only the first part of it.
            $table->unsignedInteger('full_amount')->nullable();
            $table->jsonb('rule')->default('{}');
            $table->index(['product_id', 'subject_id']);
        });

        // A home on a package whose fee is paid in parts.
        Schema::create('fee_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payer_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->unsignedBigInteger('listing_id');
            $table->foreignId('bill_line_id')->unique()->constrained();
            $table->string('words', 160);
            $table->unsignedInteger('total');
            $table->jsonb('rule');
            $table->date('started_on');
            $table->date('stopped_on')->nullable();
            // running, stopped (off the market, nothing more to pay) or done
            $table->string('status', 10)->default('running');
            $table->timestampsTz();
            $table->index(['listing_id', 'status']);
        });

        Schema::create('fee_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fee_plan_id')->constrained()->cascadeOnDelete();
            $table->date('from_on')->nullable();
            $table->date('to_on')->nullable();
            $table->date('due_on');
            $table->unsignedInteger('amount');
            // waiting, billed or dropped
            $table->string('status', 10)->default('waiting');
            $table->foreignId('bill_id')->nullable()->constrained();
            $table->index(['status', 'due_on']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignId('bill_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('gst');
            $table->string('reason', 300);
            // waiting, done or failed
            $table->string('status', 10)->default('waiting');
            $table->string('stripe_id', 60)->nullable()->unique();
            $table->string('problem', 200)->nullable();
            $table->string('xero_id', 40)->nullable();
            $table->string('xero_problem', 200)->nullable();
            $table->timestampsTz();
        });

        // Stripe may send the same news twice. We act on it once.
        Schema::create('stripe_news', function (Blueprint $table): void {
            $table->string('id', 80)->primary();
            $table->string('type', 80);
            $table->timestampTz('created_at');
        });

        Schema::create('bill_numbers', function (Blueprint $table): void {
            $table->string('kind', 10)->primary();
            $table->unsignedInteger('last');
        });
        DB::table('bill_numbers')->insert([['kind' => 'bill', 'last' => 0], ['kind' => 'refund', 'last' => 0]]);
    }

    public function down(): void
    {
        foreach (['bill_numbers', 'stripe_news', 'refunds', 'fee_parts', 'fee_plans', 'bill_lines', 'bills', 'payers', 'coupons', 'product_prices', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
