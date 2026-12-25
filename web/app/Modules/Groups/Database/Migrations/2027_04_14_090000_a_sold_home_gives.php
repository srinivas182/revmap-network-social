<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The seller of a home picks a group. When the home is sold, SRE gives it a sum from its own part.
        Schema::create('home_gifts', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // total: with the live total. name: only the name. private: nobody sees it.
            $table->string('shows', 8)->default('total');
            // What the seller saw when they chose, in cents.
            $table->unsignedInteger('promised');
            $table->unsignedInteger('given')->default(0);
            // chosen, pending, given or none
            $table->string('status', 8)->default('chosen')->index();
            $table->timestampTz('sold_at')->nullable();
            $table->timestampTz('given_at')->nullable();
            $table->timestampsTz();
            $table->index(['group_id', 'status']);
        });

        Schema::table('groups', function (Blueprint $table): void {
            // SRE added it, so it has no public page before its managers say yes.
            $table->boolean('by_sre')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn('by_sre'));
        Schema::dropIfExists('home_gifts');
    }
};
