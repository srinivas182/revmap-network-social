<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_plans', function (Blueprint $table): void {
            // The owner of the home who paid SRE directly. Null when an agent or agency paid.
            $table->unsignedBigInteger('owner_id')->nullable();
            // The address in one way of writing, so the package finds the home again with another agent.
            $table->string('place', 250)->nullable();
            // Owner: the last day to use it. Agent: the last day to bring a home back that was taken off.
            $table->date('good_until')->nullable();
            $table->unsignedSmallInteger('told_days')->nullable();
            $table->index(['good_until', 'status']);
            $table->index(['place', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::table('fee_plans', function (Blueprint $table): void {
            $table->dropIndex(['good_until', 'status']);
            $table->dropIndex(['place', 'owner_id']);
            $table->dropColumn(['owner_id', 'place', 'good_until', 'told_days']);
        });
    }
};
