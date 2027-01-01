<?php

declare(strict_types=1);

namespace App\Modules\Tools\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_checks', function (Blueprint $table): void {
            // The buyer lets the agent and the seller see these marks in a total, without a name. Off until they say so.
            $table->boolean('counts')->default(false);
            $table->index(['listing_id', 'counts']);
        });
    }

    public function down(): void
    {
        Schema::table('home_checks', fn (Blueprint $table) => $table->dropColumn('counts'));
    }
};
