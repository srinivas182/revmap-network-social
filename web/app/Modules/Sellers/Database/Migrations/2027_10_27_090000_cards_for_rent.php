<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An owner can rent the home out instead of selling it, always through an agent.
        Schema::table('property_cards', function (Blueprint $table): void {
            $table->boolean('is_rental')->default(false);
            // The rent the owner hopes for, in dollars: of a week for a home, of a year for a commercial property. Private.
            $table->unsignedInteger('rent')->nullable();
            $table->date('free_on')->nullable();
        });
        // What the agent charges to find the tenant, in weeks of rent. For a rental, percent is the part of the rent for looking after it.
        Schema::table('seller_asks', fn (Blueprint $table) => $table->decimal('weeks', 4, 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('seller_asks', fn (Blueprint $table) => $table->dropColumn('weeks'));
        Schema::table('property_cards', fn (Blueprint $table) => $table->dropColumn(['is_rental', 'rent', 'free_on']));
    }
};
