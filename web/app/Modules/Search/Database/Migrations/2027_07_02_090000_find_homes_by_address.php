<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Finds a part of an address quickly, also among many homes. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('create extension if not exists pg_trgm');
        DB::statement("create index if not exists search_homes_address on search_homes using gin ((card->>'address') gin_trgm_ops)");
    }

    public function down(): void
    {
        DB::statement('drop index if exists search_homes_address');
    }
};
