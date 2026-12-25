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
        // A group has an account of its own. Nobody can sign in to it: people act for it. So its money never mixes with that of a person.
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_group')->default(false));

        Schema::create('groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained('users');
            // The legal name and ABN that a person at SRE checked. The group cannot change them.
            $table->string('legal_name', 200);
            $table->string('abn', 11)->unique();
            $table->string('name', 120);
            // What people see now, and what waits for a person at SRE.
            $table->jsonb('page')->nullable();
            $table->jsonb('draft')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->string('reason', 300)->nullable();
            // draft, live or stopped
            $table->string('status', 10)->default('draft')->index();
            $table->timestampTz('live_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('group_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // manager or supporter
            $table->string('role', 10);
            // invited or active
            $table->string('status', 10);
            $table->string('email')->nullable();
            $table->char('token', 40)->nullable()->unique();
            $table->unsignedBigInteger('invited_by')->nullable();
            // A supporter chooses if their name is on the page.
            $table->boolean('is_shown')->default(false);
            // Their shares count for this group unless they choose something else.
            $table->boolean('is_first')->default(false);
            $table->timestampTz('since')->nullable();
            $table->timestampsTz();
            $table->unique(['group_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        // Anything about money or managers needs two managers.
        Schema::create('group_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            // pay, bank or remove
            $table->string('kind', 10);
            $table->string('words', 300);
            $table->text('data');
            // waiting, agreed or no
            $table->string('status', 10)->index();
            $table->unsignedBigInteger('asked_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
        });

        DB::unprepared(<<<'SQL'
            alter table group_requests add constraint group_two_managers check (status <> 'agreed' or (decided_by is not null and decided_by <> asked_by));
            -- A group has one of each kind waiting at a time.
            create unique index group_requests_one on group_requests (group_id, kind) where status = 'waiting';
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('group_requests');
        Schema::dropIfExists('group_people');
        Schema::dropIfExists('groups');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_group'));
    }
};
