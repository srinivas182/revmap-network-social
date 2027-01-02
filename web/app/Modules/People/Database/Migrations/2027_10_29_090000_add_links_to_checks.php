<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pages that show who an agent is. Empty for what was sent before, and for roles without a licence.
        Schema::table('checks', function (Blueprint $table): void {
            $table->string('register_link', 500)->nullable();
            $table->string('portal_link', 500)->nullable();
            $table->string('website_link', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('checks', fn (Blueprint $table) => $table->dropColumn(['register_link', 'portal_link', 'website_link']));
    }
};
