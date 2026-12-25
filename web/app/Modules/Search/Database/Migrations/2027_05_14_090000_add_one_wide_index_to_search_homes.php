<?php

declare(strict_types=1);

namespace App\Modules\Search\Database\Migrations;

use App\Modules\Search\Contracts\Marks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** So the index can be built while people keep searching. */
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('alter table search_homes add column if not exists marks integer not null default 0');

        $marks = implode(' + ', array_map(fn (int $place): string => 'case when ? = any(features) then '.(1 << $place).' else 0 end', array_keys(Marks::NAMES)));
        DB::update("update search_homes set marks = {$marks} where features <> '{}'", Marks::NAMES);

        // One index holds almost every filter, so a map of a whole state is counted without opening the homes.
        // With 5 million homes this took the map of a state from 47 seconds to under 1.
        DB::statement('create index concurrently if not exists search_homes_cover on search_homes (market, since, listing_id) include (state, suburb, postcode, kind, category, price, beds, baths, cars, land, exact, next_visit, marks, place)');
        // The page of a suburb counts and averages every home it ever had.
        DB::statement('create index concurrently if not exists search_homes_suburb_facts on search_homes (suburb) include (market, kind, price, agent_id, ended_on, since)');
        // That only works while the table is tidy, so the database tidies it after 1 in 50 rows, not 1 in 5.
        DB::statement('alter table search_homes set (autovacuum_vacuum_scale_factor = 0.02, autovacuum_vacuum_insert_scale_factor = 0.02, autovacuum_analyze_scale_factor = 0.02)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists search_homes_cover, search_homes_suburb_facts');
        DB::statement('alter table search_homes drop column if exists marks');
        DB::statement('alter table search_homes reset (autovacuum_vacuum_scale_factor, autovacuum_vacuum_insert_scale_factor, autovacuum_analyze_scale_factor)');
    }
};
