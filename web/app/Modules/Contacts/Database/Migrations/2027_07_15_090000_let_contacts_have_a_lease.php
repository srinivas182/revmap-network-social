<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // For renters and landlords.
        Schema::table('contacts', function (Blueprint $table): void {
            $table->date('lease_from')->nullable();
            $table->date('lease_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['lease_from', 'lease_until']));
    }
};
