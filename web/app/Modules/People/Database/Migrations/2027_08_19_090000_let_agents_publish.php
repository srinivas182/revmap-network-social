<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Agents and property managers may pay for the package of a home, as before the move. An agency can take it away in Team. */
return new class extends Migration
{
    public function up(): void
    {
        // An agent who asked an agency, and was let in, got no right at all by mistake. They get what every new agent has.
        foreach (['agent' => '["listings", "crm", "leads", "offers", "inspections", "messages", "reports", "publish"]', 'property-manager' => '["listings", "crm", "leads", "inspections", "messages", "reports", "publish"]'] as $role => $usual) {
            DB::update("update memberships set permissions = ?::jsonb where role = ? and agency_id is not null and permissions = '[]'::jsonb and status <> 'ended'", [$usual, $role]);
        }

        foreach (['memberships' => "and status <> 'ended'", 'invitations' => 'and accepted_at is null and ended_at is null'] as $table => $open) {
            DB::update("update {$table} set permissions = (permissions || '[\"publish\"]'::jsonb) where permissions is not null and role in ('agent', 'property-manager') and permissions @> '[\"listings\"]'::jsonb and not permissions @> '[\"publish\"]'::jsonb {$open}");
        }

        // Someone who invites agents can only give what they may do themselves.
        DB::update("update memberships set permissions = (permissions || '[\"publish\"]'::jsonb) where permissions is not null and role = 'staff' and permissions @> '[\"team\", \"billing\"]'::jsonb and not permissions @> '[\"publish\"]'::jsonb and status <> 'ended'");
    }

    public function down(): void {}
};
