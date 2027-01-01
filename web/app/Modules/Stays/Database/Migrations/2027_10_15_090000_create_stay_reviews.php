<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guest and owner each write one, and neither sees the other's before both wrote or the time is over.
        Schema::create('stay_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            // guest: about the home. owner: about the guest, and only other owners see it.
            $table->string('side', 5);
            $table->unsignedSmallInteger('stars');
            $table->string('words', 1000)->nullable();
            $table->timestamp('shown_at')->nullable();
            $table->string('answer', 600)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hidden_why', 20)->nullable();
            $table->timestamps();
            $table->unique(['stay_trip_id', 'side']);
            $table->index(['stay_id', 'side', 'shown_at']);
        });

        Schema::table('stay_trips', function (Blueprint $table): void {
            $table->timestamp('asked_review_at')->nullable();
            // The guest said yes: people in their network may see that they stayed here.
            $table->boolean('shows_friends')->default(false);
        });

        Schema::table('stay_reports', function (Blueprint $table): void {
            $table->foreignId('review_id')->nullable()->constrained('stay_reviews')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stay_reports', fn (Blueprint $table) => $table->dropConstrainedForeignId('review_id'));
        Schema::table('stay_trips', fn (Blueprint $table) => $table->dropColumn(['asked_review_at', 'shows_friends']));
        Schema::dropIfExists('stay_reviews');
    }
};
