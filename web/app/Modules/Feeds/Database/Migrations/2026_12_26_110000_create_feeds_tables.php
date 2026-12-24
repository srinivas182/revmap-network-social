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
        // One agency's link to one CRM.
        Schema::create('feed_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('crm', 30);
            // The code the CRM writes in every file, such as XNWXNW.
            $table->string('code', 60)->unique();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->boolean('is_on')->default(true);
            $table->timestampTz('last_received_at')->nullable();
            $table->timestampTz('last_applied_at')->nullable();
            $table->timestampsTz();
        });

        // Every file exactly as it came, so nothing is ever lost.
        Schema::create('feed_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('connection_id')->nullable()->constrained('feed_connections')->nullOnDelete();
            $table->string('way', 10);
            $table->string('name', 200)->nullable();
            $table->string('path', 150);
            $table->unsignedInteger('size');
            // waiting, done or failed
            $table->string('status', 10)->index();
            $table->string('error', 300)->nullable();
            $table->unsignedInteger('listings')->default(0);
            $table->timestampTz('created_at')->index();
            $table->timestampTz('read_at')->nullable();
        });

        // Each listing inside a file, processed on its own.
        Schema::create('feed_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('message_id')->constrained('feed_messages')->cascadeOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained('feed_connections')->cascadeOnDelete();
            $table->string('code', 60)->index();
            $table->string('external_id', 100);
            $table->timestampTz('modified_at');
            $table->jsonb('payload');
            // waiting, nobody, new, changed, same, older, unknown or failed
            $table->string('status', 10);
            $table->unsignedSmallInteger('tries')->default(0);
            $table->string('error', 300)->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at');
            $table->timestampTz('done_at')->nullable();
            $table->index(['connection_id', 'status', 'modified_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['feed_items', 'feed_messages', 'feed_connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
