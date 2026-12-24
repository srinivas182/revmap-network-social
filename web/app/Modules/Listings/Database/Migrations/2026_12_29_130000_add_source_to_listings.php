<?php

declare(strict_types=1);

namespace App\Modules\Listings\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            // Which CRM link looks after this home, so two CRMs never fight over it.
            $table->string('source', 40)->nullable();
            $table->index(['agency_id', 'source']);
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex(['agency_id', 'source']);
            $table->dropColumn('source');
        });
    }
};
