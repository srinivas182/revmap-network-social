<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Fifteen million addresses, and a page that counts them for a few postcodes. It is built beside the work, so the site stays open. */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement('create index concurrently if not exists place_addresses_postcode on place_addresses (postcode)');
    }

    public function down(): void
    {
        DB::statement('drop index concurrently if exists place_addresses_postcode');
    }
};
