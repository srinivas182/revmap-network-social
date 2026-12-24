<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signed_in_devices', function (Blueprint $table): void {
            // Only for the phone app. A browser keeps its own cookie.
            $table->char('token_hash', 64)->nullable()->unique();
        });

        Schema::table('users', function (Blueprint $table): void {
            // The day everything about this person goes. They can come back until then.
            $table->timestampTz('closes_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('closes_at'));
        Schema::table('signed_in_devices', fn (Blueprint $table) => $table->dropColumn('token_hash'));
    }
};
