<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What was ordered lasts as long as it said on that day, also when HQ changes the weeks later.
        Schema::table('stay_orders', function (Blueprint $table): void {
            $table->unsignedSmallInteger('weeks')->default(4);
        });
    }

    public function down(): void
    {
        Schema::table('stay_orders', function (Blueprint $table): void {
            $table->dropColumn('weeks');
        });
    }
};
