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
        // Server, user name, password and folder. It holds a password, so all of it is encrypted.
        Schema::table('feed_connections', fn (Blueprint $table) => $table->text('ftp')->nullable());

        // Files we have read. We never change or remove anything on the agency's server.
        Schema::create('feed_ftp_files', function (Blueprint $table): void {
            $table->foreignId('connection_id')->constrained('feed_connections')->cascadeOnDelete();
            $table->string('name', 200);
            // Size and time together. When a file is sent again, this changes.
            $table->string('mark', 60);
            $table->timestampTz('read_at');
            $table->primary(['connection_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feed_ftp_files');
        Schema::table('feed_connections', fn (Blueprint $table) => $table->dropColumn('ftp'));
    }
};
