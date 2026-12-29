<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The lines that someone drew, encrypted. The typed name stays beside it.
        Schema::table('tax_profiles', fn (Blueprint $table) => $table->text('signed_drawing')->nullable());
    }

    public function down(): void
    {
        Schema::table('tax_profiles', fn (Blueprint $table) => $table->dropColumn('signed_drawing'));
    }
};
