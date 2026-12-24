<?php

declare(strict_types=1);

namespace App\Modules\Search\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One flat row for each home people can see. It is made from the listings, so it can be rebuilt at any time.
        Schema::create('search_homes', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->primary();
            $table->string('market', 4);
            $table->string('status', 12);
            $table->string('kind', 12);
            $table->string('category', 40);
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedSmallInteger('beds')->nullable();
            $table->unsignedSmallInteger('baths')->nullable();
            $table->unsignedSmallInteger('cars')->nullable();
            $table->unsignedBigInteger('land')->nullable();
            $table->string('suburb', 100);
            $table->string('state', 3);
            $table->char('postcode', 4);
            $table->boolean('exact')->default(false);
            $table->timestampTz('next_visit')->nullable();
            $table->timestampTz('since');
            $table->jsonb('card');
            $table->index(['market', 'suburb', 'since']);
            $table->index(['market', 'postcode', 'since']);
            $table->index(['market', 'state', 'since']);
            $table->index(['market', 'since', 'listing_id']);
            $table->index(['market', 'price', 'listing_id']);
            $table->index(['market', 'next_visit', 'listing_id']);
        });
        DB::statement('alter table search_homes add column place point, add column features text[] not null default \'{}\', add column words tsvector');
        DB::statement('create index search_homes_place on search_homes using gist (place)');
        DB::statement('create index search_homes_features on search_homes using gin (features)');
        DB::statement('create index search_homes_words on search_homes using gin (words)');

        Schema::create('saved_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // The private link that lets a partner or friend join.
            $table->char('token', 32)->unique();
            $table->timestampsTz();
        });

        Schema::create('saved_folder_people', function (Blueprint $table): void {
            $table->foreignId('folder_id')->constrained('saved_folders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->primary(['folder_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('saved_homes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folder_id')->constrained('saved_folders')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 300)->nullable();
            $table->timestampTz('created_at');
            $table->unique(['folder_id', 'listing_id']);
            $table->index('listing_id');
        });

        Schema::create('saved_searches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->jsonb('filters');
            // instant, daily, weekly or never
            $table->string('often', 8);
            // Copied out of the filters, so a new home is only compared with searches it could fit.
            $table->string('market', 4);
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
        });
        DB::statement('alter table saved_searches add column places text[] not null default \'{}\'');
        DB::statement('create index saved_searches_places on saved_searches using gin (places)');

        // Which homes each search has already told about. The key is what stops a second alert.
        Schema::create('saved_search_homes', function (Blueprint $table): void {
            $table->foreignId('search_id')->constrained('saved_searches')->cascadeOnDelete();
            $table->unsignedBigInteger('listing_id');
            // seen, waiting or sent
            $table->string('status', 7);
            $table->timestampTz('created_at');
            $table->primary(['search_id', 'listing_id']);
        });
        DB::statement("create index saved_search_homes_waiting on saved_search_homes (search_id) where status = 'waiting'");
    }

    public function down(): void
    {
        foreach (['saved_search_homes', 'saved_searches', 'saved_homes', 'saved_folder_people', 'saved_folders', 'search_homes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
