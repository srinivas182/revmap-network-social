<?php

declare(strict_types=1);

namespace App\Modules\Rewards\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The percentages of the package on the day it was paid. Null: those of the rule.
        Schema::table('reward_sources', fn (Blueprint $table) => $table->jsonb('terms')->nullable());
    }

    public function down(): void
    {
        Schema::table('reward_sources', fn (Blueprint $table) => $table->dropColumn('terms'));
    }
};
