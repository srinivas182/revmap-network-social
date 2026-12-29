<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What someone said before they changed it, the oldest first.
        Schema::table('pilot_days', fn (Blueprint $table) => $table->jsonb('before')->nullable());
    }

    public function down(): void
    {
        Schema::table('pilot_days', fn (Blueprint $table) => $table->dropColumn('before'));
    }
};
