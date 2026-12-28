<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // {"roles": ["agent"], "agencies": [3], "people": [12]}
        Schema::table('feature_switches', fn (Blueprint $table) => $table->jsonb('chosen')->nullable());
    }

    public function down(): void
    {
        Schema::table('feature_switches', fn (Blueprint $table) => $table->dropColumn('chosen'));
    }
};
