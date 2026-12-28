<?php

declare(strict_types=1);

namespace App\Modules\Leads\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const START = ['home' => ['visit' => 'See it', 'price' => 'Price guide', 'contract' => 'Contract', 'question' => 'Ask something'], 'agent' => ['appraisal' => 'What is my home worth?', 'selling' => 'I want to sell', 'buying' => 'I want to buy', 'renting' => 'I want to rent', 'question' => 'Ask something']];

    public function up(): void
    {
        Schema::create('ask_types', function (Blueprint $table): void {
            $table->id();
            // home or agent
            $table->string('place', 6);
            // Kept in each lead, so it never changes.
            $table->string('key', 20);
            $table->string('label', 40);
            $table->boolean('needs_words')->default(false);
            $table->boolean('is_on')->default(true);
            $table->unsignedSmallInteger('position');
            $table->timestampsTz();
            $table->unique(['place', 'key']);
        });

        foreach (self::START as $place => $all) {
            foreach (array_keys($all) as $at => $key) {
                DB::table('ask_types')->insert(['place' => $place, 'key' => $key, 'label' => $all[$key], 'needs_words' => $key === 'question', 'position' => $at, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ask_types');
    }
};
