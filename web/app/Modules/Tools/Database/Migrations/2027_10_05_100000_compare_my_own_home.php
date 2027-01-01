<?php

declare(strict_types=1);

namespace App\Modules\Tools\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The home that somebody lives in now, beside the ones they look at.
        Schema::table('seen_homes', fn (Blueprint $table) => $table->foreignId('card_id')->nullable()->constrained('property_cards')->cascadeOnDelete());
    }

    public function down(): void
    {
        Schema::table('seen_homes', fn (Blueprint $table) => $table->dropConstrainedForeignId('card_id'));
    }
};
