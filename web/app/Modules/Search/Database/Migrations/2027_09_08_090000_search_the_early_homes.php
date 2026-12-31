<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The same columns and indexes as the public search. A clock fills it within ten minutes, and each change of a home at once. */
    public function up(): void
    {
        DB::statement('create table if not exists search_early (like search_homes including all)');
    }

    public function down(): void
    {
        Schema::dropIfExists('search_early');
    }
};
