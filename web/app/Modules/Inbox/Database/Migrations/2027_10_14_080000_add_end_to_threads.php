<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A chat that belongs to something with an end, such as a holiday. After this it can only be read.
        Schema::table('threads', function (Blueprint $table): void {
            $table->timestampTz('ends_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('threads', fn (Blueprint $table) => $table->dropColumn('ends_at'));
    }
};
