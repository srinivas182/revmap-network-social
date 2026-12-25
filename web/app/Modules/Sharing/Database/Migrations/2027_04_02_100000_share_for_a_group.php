<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // user_id is who gets the credit. by_user_id is the member who shared it for a group.
        Schema::table('share_links', function (Blueprint $table): void {
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('by_user_id');
            $table->dropUnique(['user_id', 'path']);
        });
        DB::statement('create unique index share_links_one on share_links (user_id, coalesce(by_user_id, 0), path)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists share_links_one');
        Schema::table('share_links', fn (Blueprint $table) => $table->dropConstrainedForeignId('by_user_id'));
    }
};
