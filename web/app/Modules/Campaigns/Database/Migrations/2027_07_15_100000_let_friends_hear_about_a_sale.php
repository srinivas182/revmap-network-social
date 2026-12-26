<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A few people whom a seller or a buyer wants to tell. They get one question, and nothing more before they say yes.
        Schema::create('campaign_friends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->text('email');
            $table->char('person', 64);
            $table->char('token', 40)->unique();
            $table->timestampTz('said_yes_at')->nullable();
            $table->timestampTz('said_no_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'person']);
            $table->index(['person', 'created_at']);
        });
        // The day on which someone moves, and where to.
        Schema::create('campaign_moves', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->date('moves_on');
            $table->text('address');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_moves');
        Schema::dropIfExists('campaign_friends');
    }
};
