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
        // Who the person is for the tax office, and where their money goes.
        Schema::create('tax_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            // person, company, trust or charity
            $table->string('kind', 10);
            $table->string('name', 200);
            $table->text('address');
            $table->string('abn', 11)->nullable();
            $table->string('abn_name', 200)->nullable();
            $table->boolean('gst')->default(false);
            // Without an ABN: hobby, or nothing. With nothing, tax is held back.
            $table->string('statement', 10)->nullable();
            // The exact words they signed, who signed, and when.
            $table->text('signed_words');
            $table->string('signed_by', 120);
            $table->timestampTz('signed_at');
            // Encrypted. The mark finds two members with one account without reading it.
            $table->text('bank');
            $table->string('bank_end', 3);
            $table->char('bank_mark', 64)->index();
            $table->timestampTz('bank_at');
            // waiting, ok or refused
            $table->string('status', 10)->index();
            $table->jsonb('doubts')->nullable();
            $table->string('reason', 300)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('payout_batches', function (Blueprint $table): void {
            $table->id();
            // Airwallex takes a number once. This is what makes a second payment impossible.
            $table->uuid('request_id')->unique();
            // prepared, back, sending, sent, stuck or done
            $table->string('status', 10)->index();
            $table->unsignedInteger('people');
            $table->unsignedBigInteger('cents');
            $table->unsignedTinyInteger('needs')->default(1);
            $table->unsignedBigInteger('prepared_by');
            $table->unsignedBigInteger('agreed_by')->nullable();
            $table->unsignedBigInteger('agreed_too_by')->nullable();
            $table->string('outside_id', 80)->nullable()->unique();
            $table->string('problem', 500)->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestampTz('agreed_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('withdrawals', function (Blueprint $table): void {
            $table->id();
            // Not tied to the person's row: tax law asks us to keep these when an account is closed.
            $table->unsignedBigInteger('user_id')->index();
            $table->uuid('request_id')->unique();
            // asked, prepared, sending, sent, paid, failed or cancelled
            $table->string('status', 10)->index();
            // What leaves the wallet, GST on top, tax held back, and what the bank gets.
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('gst')->default(0);
            $table->boolean('gst_on_top')->default(false);
            $table->unsignedBigInteger('held')->default(0);
            $table->unsignedBigInteger('net');
            // invoice (made for them, with GST) or note
            $table->string('paper', 10);
            $table->text('to');
            $table->char('bank_mark', 64);
            $table->timestampTz('from_at');
            $table->foreignId('batch_id')->nullable()->constrained('payout_batches');
            $table->string('transfer_id', 80)->nullable()->unique();
            $table->string('reason', 300)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('returned_at')->nullable();
            $table->timestampsTz();
        });

        // Tax papers. Written once, never changed: a mistake gets a new paper.
        Schema::create('tax_papers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('no')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->foreignId('withdrawal_id')->constrained();
            // invoice, note or adjustment
            $table->string('kind', 12);
            $table->bigInteger('gross');
            $table->bigInteger('gst');
            $table->bigInteger('held');
            $table->bigInteger('net');
            $table->text('data');
            $table->timestampTz('at')->index();
            $table->unique(['withdrawal_id', 'kind']);
        });

        DB::unprepared(<<<'SQL'
            -- No single person can pay money out alone. The database says no too.
            alter table payout_batches add constraint payouts_two_people check (
                (agreed_by is null or agreed_by <> prepared_by)
                and (agreed_too_by is null or (agreed_too_by <> prepared_by and agreed_too_by <> agreed_by))
                and (status in ('prepared', 'back') or (agreed_by is not null and (needs < 2 or agreed_too_by is not null))));
            alter table withdrawals add constraint withdrawals_add_up check (net = gross - held + case when gst_on_top then gst else 0 end and net > 0);
            create or replace function tax_paper_is_permanent() returns trigger language plpgsql as $$
            begin
                raise exception 'A tax paper is never changed. Make a new one.';
            end $$;
            create trigger tax_papers_permanent before update or delete on tax_papers for each row execute function tax_paper_is_permanent();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_papers');
        Schema::dropIfExists('withdrawals');
        Schema::dropIfExists('payout_batches');
        Schema::dropIfExists('tax_profiles');
        DB::unprepared('drop function if exists tax_paper_is_permanent;');
    }
};
