<?php

declare(strict_types=1);

namespace App\Modules\Leads\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An enquiry is a question that somebody asked on SRE. A lead is a person that an agent or a member brought. */
return new class extends Migration
{
    public function up(): void
    {
        // ask or own
        Schema::table('lead_stages', fn (Blueprint $table) => $table->string('list', 3)->default('ask'));
        Schema::table('leads', function (Blueprint $table): void {
            $table->string('list', 3)->default('ask');
            // buyer, seller, tenant or investor
            $table->string('type', 8)->nullable();
            $table->index(['board', 'list']);
        });

        // Whoever was referred is a lead. They keep the stage they are in.
        DB::statement("insert into lead_stages (board, name, kind, position, list, created_at, updated_at) select board, name, kind, position, 'own', now(), now() from lead_stages where board in (select board from leads where kind = 'referral') order by board, position, id");
        DB::statement("update leads set list = 'own', type = (select lower(split_part(leads.about, ' ', 2)) where split_part(leads.about, ' ', 1) = 'Referred' and lower(split_part(leads.about, ' ', 2)) in ('buyer', 'seller', 'tenant', 'investor')),
            stage_id = (select twin.id from lead_stages twin join lead_stages mine on mine.id = leads.stage_id where twin.list = 'own' and twin.board = mine.board and twin.name = mine.name and twin.position = mine.position order by twin.id limit 1)
            where kind = 'referral' and exists (select 1 from lead_stages twin join lead_stages mine on mine.id = leads.stage_id where twin.list = 'own' and twin.board = mine.board and twin.name = mine.name and twin.position = mine.position)");
    }

    public function down(): void
    {
        DB::statement("update leads set stage_id = coalesce((select twin.id from lead_stages twin join lead_stages mine on mine.id = leads.stage_id where twin.list = 'ask' and twin.board = mine.board order by (twin.name = mine.name) desc, twin.position limit 1), stage_id) where list = 'own'");
        DB::statement("delete from lead_stages where list = 'own' and id not in (select stage_id from leads)");
        Schema::table('leads', function (Blueprint $table): void {
            $table->dropIndex(['board', 'list']);
            $table->dropColumn(['list', 'type']);
        });
        Schema::table('lead_stages', fn (Blueprint $table) => $table->dropColumn('list'));
    }
};
