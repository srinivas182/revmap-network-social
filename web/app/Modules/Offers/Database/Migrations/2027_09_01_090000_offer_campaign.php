<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Buyers who follow a campaign. They hear the news, also before they offer.
        Schema::create('offer_buyers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('round_id')->constrained('offer_rounds')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('at');
            $table->unique(['round_id', 'user_id']);
        });

        DB::statement('insert into offer_buyers (round_id, user_id, at) select round_id, user_id, min(created_at) from offers where user_id is not null group by round_id, user_id on conflict do nothing');
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_buyers');
    }
};
