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
        Schema::table('search_homes', fn (Blueprint $table) => $table->jsonb('with_agents')->default('[]'));
    }

    public function down(): void
    {
        Schema::table('search_homes', fn (Blueprint $table) => $table->dropColumn('with_agents'));
    }
};
