<?php

declare(strict_types=1);

namespace App\Modules\Listings\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            // The CRM owns everything down to the next comment, when the listing comes from one.
            $table->string('external_id', 100)->nullable();
            $table->timestampTz('source_modified_at')->nullable();
            $table->char('source_hash', 64)->nullable();
            $table->string('kind', 12);
            $table->boolean('is_rental')->default(false);
            $table->string('category', 40)->nullable();
            $table->string('status', 12)->default('draft');
            $table->string('unit', 20)->nullable();
            $table->string('street_number', 30)->nullable();
            $table->string('street', 120)->nullable();
            $table->string('suburb', 80)->nullable();
            $table->string('state', 3)->nullable();
            $table->char('postcode', 4)->nullable();
            $table->boolean('show_address')->default(true);
            $table->unsignedBigInteger('price')->nullable();
            $table->string('price_text', 80)->nullable();
            $table->boolean('show_price')->default(true);
            $table->unsignedInteger('rent_week')->nullable();
            $table->unsignedInteger('bond')->nullable();
            $table->date('available_on')->nullable();
            $table->unsignedSmallInteger('beds')->nullable();
            $table->unsignedSmallInteger('baths')->nullable();
            $table->unsignedSmallInteger('cars')->nullable();
            $table->unsignedBigInteger('land_m2')->nullable();
            $table->unsignedBigInteger('building_m2')->nullable();
            $table->string('headline', 150)->nullable();
            $table->text('description')->nullable();
            $table->jsonb('features')->default('[]');
            $table->string('authority', 20)->nullable();
            $table->timestampTz('auction_at')->nullable();
            $table->unsignedBigInteger('sold_price')->nullable();
            $table->boolean('show_sold_price')->default(true);
            $table->date('sold_on')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('tour_url', 500)->nullable();
            $table->jsonb('crm_agent')->nullable();
            $table->jsonb('notes')->default('[]');

            // SRE owns these. An update from a CRM never touches them.
            $table->string('package', 40)->nullable();
            $table->unsignedInteger('bonus')->nullable();

            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->unique(['agency_id', 'external_id']);
            $table->index(['agency_id', 'status', 'updated_at']);
            $table->index(['agent_id', 'status']);
            $table->index(['status', 'state', 'postcode']);
        });

        Schema::create('listing_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('source', 1000)->nullable();
            $table->char('source_key', 64);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('caption', 150)->nullable();
            // waiting, ready or failed
            $table->string('status', 10)->default('waiting')->index();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->string('error', 200)->nullable();
            $table->char('place', 1)->nullable();
            $table->string('path', 150)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->timestampsTz();
            $table->unique(['listing_id', 'source_key']);
            $table->index(['listing_id', 'kind', 'position']);
        });

        Schema::create('listing_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unique(['listing_id', 'starts_at']);
        });

        Schema::create('listing_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10);
            $table->string('kind', 20);
            $table->jsonb('changes');
            $table->timestampTz('created_at');
            $table->index(['listing_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['listing_events', 'listing_visits', 'listing_media', 'listings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
