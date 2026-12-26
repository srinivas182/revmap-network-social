<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Takes a home off the market, or cuts its price by half. A few in a day are normal, many at once are not.
        Schema::table('feed_items', fn (Blueprint $table) => $table->boolean('is_risky')->nullable());
        Schema::table('feed_connections', fn (Blueprint $table) => $table->timestampTz('held_at')->nullable());
        // From where an agency's CRM signs in to our FTP server. Only the first part of the address.
        Schema::create('feed_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('feed_connections')->cascadeOnDelete();
            $table->string('place', 45);
            $table->timestampTz('first_at');
            $table->timestampTz('last_at');
            $table->unique(['connection_id', 'place']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_places');
        Schema::table('feed_connections', fn (Blueprint $table) => $table->dropColumn('held_at'));
        Schema::table('feed_items', fn (Blueprint $table) => $table->dropColumn('is_risky'));
    }
};
