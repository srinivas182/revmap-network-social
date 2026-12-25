<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A home that someone paid to show first, for a time.
        Schema::create('boosts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            // boost or featured
            $table->string('kind', 8);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('bill_id')->nullable();
            $table->string('name', 60);
            // What was paid, in cents. A higher one stands first.
            $table->unsignedInteger('paid')->default(0);
            $table->char('postcode', 4);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            // How it was before: place, of, people and asks for each day.
            $table->jsonb('before');
            // The same days again for free, because it did not help.
            $table->foreignId('again_of')->nullable()->unique()->constrained('boosts')->nullOnDelete();
            $table->timestampTz('told_at')->nullable();
            $table->string('ended_why', 100)->nullable();
            // Paid, but the home had gone by then. SRE gives the money back.
            $table->boolean('is_owed')->default(false);
            $table->timestampsTz();
            $table->unique(['bill_id', 'listing_id', 'kind']);
            $table->index(['kind', 'ends_at']);
            $table->index('listing_id');
        });

        Schema::create('boost_shows', function (Blueprint $table): void {
            $table->foreignId('boost_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('shown')->default(0);
            $table->primary(['boost_id', 'day']);
        });

        // Where a home stood in its suburb, once a day while someone pays for it.
        Schema::create('home_ranks', function (Blueprint $table): void {
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('place');
            $table->unsignedInteger('of');
            $table->primary(['listing_id', 'day']);
        });

        // Someone paid to see homes first. It ends by itself; nobody is charged again.
        Schema::create('early_passes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestampTz('ends_at')->index();
            // places (suburbs), most (dollars) and beds
            $table->jsonb('wants');
            // Which bill gave how many days, so one bill counts once and only its own days go when it is paid back.
            $table->jsonb('bills')->default('{}');
            $table->timestampTz('told_end_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('early_guests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->char('token', 40)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampsTz();
            $table->unique(['listing_id', 'email']);
            $table->index(['user_id', 'listing_id']);
        });

        // When a home in Early Access opens for everyone.
        Schema::create('home_phases', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestampTz('started_at');
            $table->timestampTz('early_until');
            // Coming soon until then; the same as early_until when there is no Coming soon.
            $table->timestampTz('soon_until');
            $table->timestampTz('told_at')->nullable();
            $table->timestampsTz();
            $table->index('soon_until');
        });
    }

    public function down(): void
    {
        foreach (['home_phases', 'early_guests', 'early_passes', 'home_ranks', 'boost_shows', 'boosts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
