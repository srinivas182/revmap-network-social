<?php

declare(strict_types=1);

use App\Platform\Roles\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Before sprint 52 a pause by SRE and a licence that ended had the same word. A role without a licence, or with one
     * that is still good, was paused by SRE.
     */
    public function up(): void
    {
        $withLicence = array_column(array_filter(Role::cases(), fn (Role $one): bool => $one->needsLicence()), 'value');

        DB::table('memberships')->where('status', 'paused')->where(fn ($any) => $any->whereNotIn('role', $withLicence)->orWhere('licence_expires_on', '>=', today()->toDateString()))->update(['status' => 'stopped', 'updated_at' => now()]);
    }

    public function down(): void {}
};
