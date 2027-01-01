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
        // An agent at an appraisal starts the card. It is the agent's until the owner says yes, and never part of the agent's own sales.
        Schema::table('property_cards', fn (Blueprint $table) => $table->boolean('is_for_other')->default(false));
        Schema::table('home_records', fn (Blueprint $table) => $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete());

        Schema::create('record_gifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->unique()->constrained('home_records')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('email', 190);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('sent_at')->nullable();
            $table->unsignedTinyInteger('sent')->default(0);
            $table->timestampTz('created_at');
            $table->index('agent_id');
        });

        // A card that Soldly sends after one yes of the seller. It waits here until they sign in and take it.
        Schema::create('record_arrivals', function (Blueprint $table): void {
            $table->id();
            $table->string('remote_id', 80)->unique();
            $table->string('token_hash', 64)->unique();
            $table->string('email', 190);
            // Encrypted: address, rooms, appliances and prices
            $table->text('payload');
            $table->jsonb('photos')->default('[]');
            $table->timestampTz('ends_at');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_arrivals');
        Schema::dropIfExists('record_gifts');
        Schema::table('home_records', fn (Blueprint $table) => $table->dropConstrainedForeignId('agent_id'));
        Schema::table('property_cards', fn (Blueprint $table) => $table->dropColumn('is_for_other'));
    }
};
