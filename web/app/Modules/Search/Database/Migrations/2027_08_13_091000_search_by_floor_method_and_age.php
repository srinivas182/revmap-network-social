<?php

declare(strict_types=1);

namespace App\Modules\Search\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table search_homes add column if not exists floor bigint, add column if not exists auction boolean not null default false, add column if not exists is_new boolean');
        // The homes that are here already.
        DB::statement("update search_homes set floor = listings.building_m2, auction = listings.auction_at is not null or lower(coalesce(listings.authority, '')) = 'auction' from listings where listings.id = search_homes.listing_id");
    }

    public function down(): void
    {
        DB::statement('alter table search_homes drop column if exists floor, drop column if exists auction, drop column if exists is_new');
    }
};
