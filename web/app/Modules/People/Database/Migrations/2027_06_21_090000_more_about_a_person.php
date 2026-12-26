<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_profiles', function (Blueprint $table): void {
            $table->jsonb('links')->nullable();
            $table->string('address', 160)->nullable();
            $table->string('calendar_link', 250)->nullable();
            $table->jsonb('signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('agent_profiles', fn (Blueprint $table) => $table->dropColumn(['links', 'address', 'calendar_link', 'signature']));
    }
};
