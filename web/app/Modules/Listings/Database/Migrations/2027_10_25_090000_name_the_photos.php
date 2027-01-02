<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->string('caption', 400)->nullable()->change();
            // What the photo shows, such as Kitchen. by_ai until a person chose or kept it.
            $table->string('room', 30)->nullable();
            $table->boolean('by_ai')->default(false);
            // What AI would write under it. Only the agent sees this, and uses it or not.
            $table->string('hint', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', fn (Blueprint $table) => $table->dropColumn(['room', 'by_ai', 'hint']));
    }
};
