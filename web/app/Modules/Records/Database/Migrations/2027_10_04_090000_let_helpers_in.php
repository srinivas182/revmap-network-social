<?php

declare(strict_types=1);

namespace App\Modules\Records\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A photographer, a trade or family adds to some rooms, by a link that ends.
        Schema::create('record_helpers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->constrained('home_records')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('kind', 20);
            $table->string('token_hash', 64)->unique();
            // Encrypted, so the owner can send the same link once more
            $table->text('token');
            $table->jsonb('rooms');
            $table->timestampTz('ends_at');
            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('created_at');
            $table->index('record_id');
        });

        foreach (['record_photos', 'record_things'] as $one) {
            Schema::table($one, fn (Blueprint $table) => $table->foreignId('helper_id')->nullable()->constrained('record_helpers')->nullOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['record_photos', 'record_things'] as $one) {
            Schema::table($one, fn (Blueprint $table) => $table->dropConstrainedForeignId('helper_id'));
        }

        Schema::dropIfExists('record_helpers');
    }
};
