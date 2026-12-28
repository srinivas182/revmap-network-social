<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The person who invited the agent, and five levels above, in hundredths of a percent. SRE changes them on the page. */
    private const SHARES = [2000, 1000, 500, 300, 100, 100];

    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60);
            $table->string('summary', 200)->nullable();
            $table->jsonb('points')->default('[]');
            $table->jsonb('roles');
            // Cents with GST.
            $table->unsignedInteger('monthly');
            $table->unsignedInteger('yearly');
            $table->unsignedSmallInteger('trial_days')->default(30);
            // After so many days the price goes to the later one. Empty: the price stays.
            $table->unsignedSmallInteger('later_after')->nullable();
            $table->unsignedInteger('later_monthly')->nullable();
            $table->unsignedInteger('later_yearly')->nullable();
            $table->boolean('is_on')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestampsTz();
        });
        $plan = fn (string $name, string $summary, array $points, array $roles, int $month, int $year, int $at): array => ['name' => $name, 'summary' => $summary, 'points' => json_encode($points), 'roles' => json_encode($roles), 'monthly' => $month, 'yearly' => $year, 'trial_days' => 30, 'position' => $at, 'created_at' => now(), 'updated_at' => now()];
        DB::table('subscription_plans')->insert([
            $plan('Agent', 'For one agent.', ['Your own page and listings', 'Leads, enquiries and inspections', 'Contacts, tasks and calendar'], ['agent', 'buyers-agent', 'property-manager'], 4900, 49000, 10),
            $plan('Agency', 'For the whole agency. The agents in it pay nothing extra.', ['Everything in Agent, for the whole team', 'Team and offices', 'Reports for the agency'], ['agency'], 14900, 149000, 20),
        ]);

        Schema::create('subscription_levels', function (Blueprint $table): void {
            $table->unsignedSmallInteger('level')->primary();
            $table->unsignedSmallInteger('share');
        });
        DB::table('subscription_levels')->insert(array_map(fn (int $share, int $at): array => ['level' => $at + 1, 'share' => $share], self::SHARES, array_keys(self::SHARES)));

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans');
            $table->string('cycle', 5)->default('month');
            // trial, active, late (the card said no) or over
            $table->string('status', 6)->default('trial');
            $table->date('trial_until');
            $table->date('paid_until')->nullable();
            $table->date('started_on')->nullable();
            // The person does not want to go on after the last day.
            $table->boolean('stops')->default(false);
            $table->unsignedSmallInteger('told_days')->nullable();
            $table->date('tried_on')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'plan_id']);
            $table->index(['status', 'paid_until']);
            $table->index('agency_id');
        });

        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('bill_id')->unique();
            // Cents without GST and without what went back: this is divided.
            $table->unsignedBigInteger('divided')->default(0);
            $table->timestampTz('paid_at');
            $table->timestampTz('ready_at')->index();
        });

        Schema::create('subscription_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('level');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('share');
            $table->unsignedBigInteger('cents')->default(0);
            $table->unique(['subscription_payment_id', 'level']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        foreach (['subscription_parts', 'subscription_payments', 'subscriptions', 'subscription_levels', 'subscription_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
