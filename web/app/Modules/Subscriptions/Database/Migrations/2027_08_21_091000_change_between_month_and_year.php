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
        Schema::table('subscriptions', function (Blueprint $table): void {
            // What somebody chose on the way to the payment page. It counts only when exactly this is paid.
            $table->string('wants', 5)->nullable();
            $table->unsignedInteger('wants_cents')->nullable();
            // month or year, from the next payment on
            $table->string('next_cycle', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['wants', 'wants_cents', 'next_cycle']));
    }
};
