<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dollars and a time for who comes early or leaves late. Empty: the owner does not offer it.
        Schema::table('stays', function (Blueprint $table): void {
            $table->string('early_from', 5)->nullable();
            $table->unsignedInteger('early_price')->nullable();
            $table->string('late_until', 5)->nullable();
            $table->unsignedInteger('late_price')->nullable();
        });

        Schema::table('stay_trips', function (Blueprint $table): void {
            $table->string('early_at', 5)->nullable();
            $table->string('late_at', 5)->nullable();
            $table->string('problem', 20)->nullable();
            $table->timestamp('problem_at')->nullable();
            $table->timestamp('problem_told_at')->nullable();
            $table->timestamp('told_rest_at')->nullable();
            $table->timestamp('told_out_at')->nullable();
            $table->timestamp('there_at')->nullable();
        });

        // What a guest with a booking asks the owner: to come early, to leave late, or other days.
        Schema::create('stay_wishes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_trip_id')->constrained()->cascadeOnDelete();
            // early, late or dates
            $table->string('kind', 10);
            $table->date('arrive')->nullable();
            $table->date('leave')->nullable();
            // Dollars that it costs more. Less than zero when the new days cost less.
            $table->integer('extra');
            // asked, yes, no or gone
            $table->string('status', 10)->default('asked');
            $table->string('words', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['stay_trip_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_wishes');
        Schema::table('stay_trips', fn (Blueprint $table) => $table->dropColumn(['early_at', 'late_at', 'problem', 'problem_at', 'problem_told_at', 'told_rest_at', 'told_out_at', 'there_at']));
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn(['early_from', 'early_price', 'late_until', 'late_price']));
    }
};
