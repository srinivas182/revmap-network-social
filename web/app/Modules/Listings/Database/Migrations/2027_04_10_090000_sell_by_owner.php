<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            // The owner runs this home without an agent. Then agent_id is the owner.
            $table->boolean('by_owner')->default(false);
            // The agent asked this seller to pay for the package.
            $table->foreignId('pay_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // How often a home was looked at. No names, and nothing that finds a person.
        Schema::create('listing_views', function (Blueprint $table): void {
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('people')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->primary(['listing_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_views');
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pay_by');
            $table->dropColumn('by_owner');
        });
    }
};
