<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_calls', fn (Blueprint $table) => $table->boolean('by_video')->default(false));
    }

    public function down(): void
    {
        Schema::table('assistant_calls', fn (Blueprint $table) => $table->dropColumn('by_video'));
    }
};
