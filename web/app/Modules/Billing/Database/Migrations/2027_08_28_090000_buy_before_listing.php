<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A package that an owner bought before the home is listed (Wes, 30 December 2026).
        Schema::create('prepaid_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bill_id')->constrained('bills')->cascadeOnDelete();
            $table->foreignId('bill_line_id')->unique()->constrained('bill_lines')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products');
            // The address written in one way, so the home is known again when an agent lists it.
            $table->string('place', 250)->index();
            $table->string('address', 250);
            // Where the person returns to after paying.
            $table->string('back', 200);
            $table->timestampTz('paid_at')->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('used_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'place']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prepaid_packages');
    }
};
