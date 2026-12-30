<?php

declare(strict_types=1);

namespace App\Modules\Subscriptions\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // {commission, levels} in hundredths of a percent. Empty: the usual levels of all plans.
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->jsonb('split')->nullable());
    }

    public function down(): void
    {
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->dropColumn('split'));
    }
};
