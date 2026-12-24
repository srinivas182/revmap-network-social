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
        // An agency or agent that signed in to Soldly and said yes. Both tokens are encrypted.
        Schema::create('feed_soldly_accounts', function (Blueprint $table): void {
            $table->foreignId('connection_id')->primary()->constrained('feed_connections')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('remote_id', 80)->index();
            $table->string('name', 150)->nullable();
            $table->text('token');
            $table->timestampTz('token_ends_at');
            // It works once. Each use gives the next one.
            $table->text('refresh');
            $table->string('cursor', 40)->nullable();
            // ok, trouble, paused (by Soldly) or ended
            $table->string('state', 10)->default('ok');
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestampTz('next_at')->index();
            $table->timestampTz('good_at')->nullable();
            $table->timestampTz('full_at')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->timestampsTz();
        });

        // What we last told Soldly about each home, so we say it once.
        Schema::create('feed_soldly_reports', function (Blueprint $table): void {
            $table->foreignId('connection_id')->constrained('feed_connections')->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->char('said', 64);
            $table->timestampTz('created_at');
            $table->primary(['connection_id', 'external_id']);
        });

        Schema::create('feed_soldly_news', function (Blueprint $table): void {
            $table->string('id', 80)->primary();
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['feed_soldly_news', 'feed_soldly_reports', 'feed_soldly_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
