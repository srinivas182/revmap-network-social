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
        // One time in which buyers may offer for one home, with the same rules for everyone.
        Schema::create('offer_rounds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            // open, agreed, done or stopped. Open and past its end means: the seller chooses.
            $table->string('status', 8)->default('open');
            $table->timestampTz('ends_at');
            // The end as it was before late offers moved it.
            $table->timestampTz('first_end');
            // An offer in the last minutes gives everyone more time. 0 is never.
            $table->unsignedSmallInteger('late_minutes')->default(0);
            // The seller may say yes before the end.
            $table->boolean('may_end_early')->default(true);
            // What every buyer sees of the others: none, count or best.
            $table->string('shows', 6)->default('count');
            $table->boolean('needs_id')->default(false);
            // deposit in percent, days to settle, conditions that are welcome, and a note
            $table->jsonb('terms');
            $table->foreignId('proposed_id')->nullable();
            $table->foreignId('chosen_id')->nullable();
            $table->timestampTz('chosen_at')->nullable();
            $table->foreignId('chosen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('how', 300)->nullable();
            $table->timestampTz('told_end_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'ends_at']);
        });
        DB::statement("create unique index offer_rounds_one_running on offer_rounds (listing_id) where status in ('open', 'agreed')");

        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('round_id')->constrained('offer_rounds')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The first buyer is 1. The record uses this number and not the name.
            $table->unsignedInteger('number');
            // in, back, chosen or out
            $table->string('status', 8)->default('in');
            // name, email and phone; removed when the person closes the account
            $table->jsonb('person')->nullable();
            $table->string('agreed', 400);
            $table->jsonb('id_files')->nullable();
            $table->timestampTz('id_at')->nullable();
            $table->timestampTz('id_gone_at')->nullable();
            // Something a person at SRE must look at. Until then other buyers do not see it in the numbers.
            $table->string('flag', 200)->nullable();
            $table->foreignId('cleared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cleared_at')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->timestampsTz();
            $table->unique(['round_id', 'user_id']);
            $table->unique(['round_id', 'number']);
        });

        Schema::create('offer_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            // In cents.
            $table->unsignedBigInteger('price');
            // Percent of the price.
            $table->unsignedSmallInteger('deposit');
            $table->unsignedSmallInteger('settle_days');
            // finance, building or sale
            $table->jsonb('conditions');
            $table->string('words', 500)->nullable();
            $table->timestampTz('at');
            $table->index(['offer_id', 'id']);
        });

        Schema::create('offer_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('round_id')->constrained('offer_rounds')->restrictOnDelete();
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->unsignedBigInteger('by_id')->nullable();
            // buyer, agent, seller, sre or clock
            $table->string('who', 8);
            $table->string('kind', 16);
            $table->string('words', 500);
            $table->timestampTz('at');
            $table->index(['round_id', 'id']);
        });

        // A record for a dispute is worth nothing when someone can change it.
        DB::unprepared(<<<'SQL'
            create or replace function offers_are_permanent() returns trigger language plpgsql as $$
            begin
                raise exception 'The record of an offer cannot be changed.';
            end $$;
            create trigger offer_versions_permanent before update or delete on offer_versions for each row execute function offers_are_permanent();
            create trigger offer_steps_permanent before update or delete on offer_steps for each row execute function offers_are_permanent();
        SQL);
    }

    public function down(): void
    {
        foreach (['offer_steps', 'offer_versions', 'offers', 'offer_rounds'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('drop function if exists offers_are_permanent');
    }
};
