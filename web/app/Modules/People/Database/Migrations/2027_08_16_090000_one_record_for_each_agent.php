<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Agents who joined an agency before their own role was approved had two records. The unused one ends. */
return new class extends Migration
{
    public function up(): void
    {
        DB::update("update memberships as own set status = 'ended', updated_at = now() where own.agency_id is null and own.approved_at is null and own.status in ('todo', 'more', 'refused') and own.role in ('agent', 'property-manager') and exists (select 1 from memberships as team where team.user_id = own.user_id and team.role = own.role and team.agency_id is not null and team.status <> 'ended')");
    }

    public function down(): void {}
};
