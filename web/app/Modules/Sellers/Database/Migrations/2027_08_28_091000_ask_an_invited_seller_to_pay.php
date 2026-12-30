<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The agent chose "Seller Paid" before the seller had an account. They are asked as soon as they join.
        Schema::table('home_sellers', function (Blueprint $table): void {
            $table->boolean('is_to_pay')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('home_sellers', function (Blueprint $table): void {
            $table->dropColumn('is_to_pay');
        });
    }
};
