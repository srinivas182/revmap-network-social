<?php

declare(strict_types=1);

namespace App\Modules\Stays\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A home for a holiday. It is not a listing for sale or rent, so nothing of those changes.
        Schema::create('stays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 120)->unique();
            $table->string('status', 10)->default('draft')->index();
            $table->string('title', 60)->nullable();
            $table->text('about')->nullable();
            $table->string('kind', 30)->nullable();
            $table->boolean('is_room')->default(false);
            $table->string('unit', 20)->nullable();
            $table->string('street_number', 30)->nullable();
            $table->string('street', 120)->nullable();
            $table->string('suburb', 80)->nullable();
            $table->string('state', 3)->nullable();
            $table->string('postcode', 4)->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('beds')->nullable();
            $table->unsignedSmallInteger('baths')->nullable();
            $table->unsignedSmallInteger('cars')->nullable();
            $table->jsonb('features')->default('[]');
            // {"1": 598, "2": 1100}: whole dollars for that many nights
            $table->jsonb('prices')->default('{}');
            $table->boolean('asks_longer')->default(false);
            $table->unsignedInteger('cleaning')->nullable();
            $table->unsignedInteger('bond')->nullable();
            $table->unsignedSmallInteger('min_nights')->default(1);
            // How the guest pays the owner: now, part or arrival
            $table->string('pays', 10)->nullable();
            $table->unsignedSmallInteger('part')->nullable();
            $table->unsignedSmallInteger('now_off')->nullable();
            $table->string('cancel', 10)->nullable();
            $table->string('cancel_words', 1000)->nullable();
            $table->string('site_link', 500)->nullable();
            $table->string('pay_link', 500)->nullable();
            // A new link of a home that is live waits here for a person at SRE. Until then the old one stays.
            $table->jsonb('next_links')->nullable();
            $table->string('arrive', 5)->default('15:00');
            $table->string('leave', 5)->default('10:00');
            $table->text('house_rules')->nullable();
            $table->string('registration', 60)->nullable();
            $table->string('video', 300)->nullable();
            $table->string('tour', 300)->nullable();
            $table->text('private_notes')->nullable();
            $table->string('right', 12)->nullable();
            $table->jsonb('proof')->default('[]');
            $table->string('reason', 300)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('live_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'postcode']);
        });

        Schema::create('stay_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->uuid('key')->unique();
            $table->string('room', 30);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('place', 20);
            $table->string('path', 200);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->timestamp('created_at')->nullable();
            $table->index(['stay_id', 'position']);
        });

        // Each change by HQ is a new version. An old one stays, because somebody agreed to it.
        Schema::create('stay_terms', function (Blueprint $table): void {
            $table->id();
            $table->string('reader', 10);
            $table->unsignedSmallInteger('version');
            $table->jsonb('points');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['reader', 'version']);
        });

        Schema::create('stay_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('version');
            $table->jsonb('points');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['stay_agreements', 'stay_terms', 'stay_photos', 'stays'] as $one) {
            Schema::dropIfExists($one);
        }
    }
};
