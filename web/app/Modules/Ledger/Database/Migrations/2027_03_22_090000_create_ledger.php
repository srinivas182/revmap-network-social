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
        // One movement of money. It is written once, and never changed or deleted.
        Schema::create('ledger_postings', function (Blueprint $table): void {
            $table->id();
            // What it is about, such as source:12 or correction:01J…
            $table->string('topic', 60)->index();
            // in, ready, check, back, divided, kept, cancelled, correction, first or paid
            $table->string('code', 12);
            $table->string('words', 300);
            $table->unsignedBigInteger('by')->nullable();
            $table->timestampTz('at')->index();
            // Each posting carries the mark of the one before it, so a change in the past would show.
            $table->char('before', 64);
            $table->char('mark', 64);
        });

        Schema::create('ledger_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('posting_id')->constrained('ledger_postings');
            // customers, sre, sharers, pending, check, ready or paid
            $table->string('account', 12);
            // Not tied to the person's row: the books stay when an account is closed, as tax law asks.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->bigInteger('cents');
            $table->string('words', 300)->nullable();
            $table->index(['user_id', 'account']);
            $table->index('posting_id');
        });

        DB::unprepared(<<<'SQL'
            create or replace function ledger_is_permanent() returns trigger language plpgsql as $$
            begin
                raise exception 'The ledger is never changed. Write a new posting.';
            end $$;
            create trigger ledger_postings_permanent before update or delete on ledger_postings for each row execute function ledger_is_permanent();
            create trigger ledger_lines_permanent before update or delete on ledger_lines for each row execute function ledger_is_permanent();
            create or replace function ledger_balances() returns trigger language plpgsql as $$
            begin
                if (select sum(cents) from ledger_lines where posting_id = new.posting_id) <> 0 then
                    raise exception 'Posting % does not balance.', new.posting_id;
                end if;
                return null;
            end $$;
            create constraint trigger ledger_lines_balance after insert on ledger_lines deferrable initially deferred for each row execute function ledger_balances();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_lines');
        Schema::dropIfExists('ledger_postings');
        DB::unprepared('drop function if exists ledger_is_permanent; drop function if exists ledger_balances;');
    }
};
