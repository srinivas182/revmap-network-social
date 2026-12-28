<?php

declare(strict_types=1);

namespace App\Modules\Listings\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Null means that nobody said it. */
    public function up(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->boolean('is_new')->nullable());
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('is_new'));
    }
};
