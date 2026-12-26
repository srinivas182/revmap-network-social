<?php

declare(strict_types=1);

namespace App\Modules\Tools\Database\Migrations;

use App\Modules\Tools\Duty;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The stamp duty of each state. HQ changes the numbers when a state does.
        Schema::create('duty_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('state', 3);
            // all, or live for a home that someone moves into
            $table->string('kind', 5);
            // Rows of: over this many dollars, a sum, and dollars for each hundred. "whole" counts from the first dollar.
            $table->jsonb('bands');
            $table->string('source', 250);
            $table->date('checked_on');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['state', 'kind']);
        });

        foreach (Duty::STARTING as [$state, $kind, $source, $bands]) {
            DB::table('duty_rates')->insert(['state' => $state, 'kind' => $kind, 'bands' => json_encode($bands), 'source' => $source, 'checked_on' => '2026-12-26', 'created_at' => now(), 'updated_at' => now()]);
        }

        // What a buyer thinks of a home that they stood in. Private, until they say otherwise.
        Schema::create('home_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            // item => good, okay or bad, and a few words
            $table->jsonb('items')->default('{}');
            $table->unsignedTinyInteger('stars')->nullable();
            $table->string('verdict', 5)->nullable();
            $table->string('price', 5)->nullable();
            $table->text('words')->nullable();
            $table->boolean('is_shown')->default(true);
            // The clock of the phone, so an old save never wins from a new one.
            $table->unsignedBigInteger('version')->default(0);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'listing_id']);
            $table->index('listing_id');
        });

        Schema::create('home_check_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('check_id')->constrained('home_checks')->cascadeOnDelete();
            $table->uuid('key')->unique();
            $table->string('item', 20)->nullable();
            $table->string('path', 160);
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['home_check_photos', 'home_checks', 'duty_rates']);
    }
};
