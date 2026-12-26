<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The network asks "who did this person introduce?" for every level.
        Schema::table('users', fn (Blueprint $table) => $table->index(['introduced_by', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['introduced_by', 'created_at']));
    }
};
