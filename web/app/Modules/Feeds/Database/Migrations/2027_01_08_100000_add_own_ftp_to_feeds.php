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
        // An account on our own FTP server, for a CRM that sends its files.
        Schema::table('feed_connections', function (Blueprint $table): void {
            $table->string('box_user', 20)->nullable()->unique();
            $table->string('box_password', 255)->nullable();
            $table->timestampTz('box_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('feed_connections', fn (Blueprint $table) => $table->dropColumn(['box_user', 'box_password', 'box_login_at']));
    }
};
