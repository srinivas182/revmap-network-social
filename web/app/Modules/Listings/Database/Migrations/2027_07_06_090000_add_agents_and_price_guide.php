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
            // Colleagues who sell this home together with the first agent.
            $table->jsonb('with_agents')->default('[]');
            // The price guide as a PDF: place, path, name, on and, from a CRM, source.
            $table->jsonb('guide')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['with_agents', 'guide']));
    }
};
