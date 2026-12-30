<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Half stays with SRE. The other half goes 65, 12, 8, 6, 5 and 4%, as for a listing. */
    private const TENANT = [3250, 600, 400, 300, 250, 200, 0, 0];

    public function up(): void
    {
        // The levels of the seller bonus move here, beside those for a home and for a shop to rent. The old table stays until a later release.
        Schema::create('referral_levels', function (Blueprint $table): void {
            $table->string('kind', 20);
            $table->unsignedSmallInteger('level');
            $table->unsignedSmallInteger('share');
            $table->primary(['kind', 'level']);
        });
        DB::table('referral_levels')->insertUsing(['kind', 'level', 'share'], DB::table('bonus_levels')->selectRaw("'seller', level, share"));

        foreach (['tenant', 'tenant-commercial'] as $kind) {
            DB::table('referral_levels')->insert(array_map(fn (int $share, int $at): array => ['kind' => $kind, 'level' => $at + 1, 'share' => $share], self::TENANT, array_keys(self::TENANT)));
        }

        // Dollars with GST that the agent agreed to pay when this tenant moves in.
        Schema::table('referrals', fn (Blueprint $table) => $table->unsignedInteger('fee')->nullable());
        // Which levels divide it.
        Schema::table('seller_bonuses', fn (Blueprint $table) => $table->string('kind', 20)->default('seller')->index());
    }

    public function down(): void
    {
        Schema::table('seller_bonuses', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('referrals', fn (Blueprint $table) => $table->dropColumn('fee'));
        Schema::dropIfExists('referral_levels');
    }
};
