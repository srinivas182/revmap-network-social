<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guests may pay when they arrive. Only an owner who takes cards can switch it off.
        Schema::table('stays', function (Blueprint $table): void {
            $table->boolean('pay_at_home')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn('pay_at_home'));
    }
};
