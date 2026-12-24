<?php

declare(strict_types=1);

namespace App\Modules\Search\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_homes', function (Blueprint $table): void {
            $table->unsignedBigInteger('agent_id')->nullable();
            $table->unsignedBigInteger('agency_id')->nullable();
            $table->date('ended_on')->nullable();
            $table->index(['agent_id', 'market', 'since']);
            $table->index(['agency_id', 'market', 'since']);
        });
    }

    public function down(): void
    {
        Schema::table('search_homes', fn (Blueprint $table) => $table->dropColumn(['agent_id', 'agency_id', 'ended_on']));
    }
};
