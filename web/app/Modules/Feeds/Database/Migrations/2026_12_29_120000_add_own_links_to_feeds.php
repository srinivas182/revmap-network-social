<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feed_connections', function (Blueprint $table): void {
            // An agent's own CRM. Empty when it belongs to the whole agency.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // Some systems, such as Soldly, give us an address to collect from. It holds a secret, so it is encrypted.
            $table->text('collect_from')->nullable();
            $table->timestampTz('collected_at')->nullable();
            $table->char('collected_hash', 64)->nullable();
            $table->string('collect_problem', 200)->nullable();
            $table->unsignedSmallInteger('collect_fails')->default(0);
            // Who paused it: agency or sre. An agency cannot undo a pause by SRE.
            $table->string('paused_by', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feed_connections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['collect_from', 'collected_at', 'collected_hash', 'collect_problem', 'collect_fails', 'paused_by']);
        });
    }
};
