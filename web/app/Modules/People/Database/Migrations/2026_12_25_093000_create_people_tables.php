<?php

declare(strict_types=1);

namespace App\Modules\People\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->char('abn', 11)->nullable()->index();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->index();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            // todo, waiting, more, active, refused, paused or ended
            $table->string('status', 10)->index();
            $table->jsonb('permissions')->nullable();
            $table->date('licence_expires_on')->nullable()->index();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->index(['agency_id', 'status']);
        });

        // A person holds each role once in each agency. The database makes sure.
        DB::statement("CREATE UNIQUE INDEX memberships_once ON memberships (user_id, role, coalesce(agency_id, 0)) WHERE status <> 'ended'");

        Schema::create('checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->index();
            $table->string('business_name', 120)->nullable();
            $table->char('abn', 11);
            $table->jsonb('abn_result')->nullable();
            $table->string('licence_number', 40)->nullable();
            $table->string('licence_state', 3)->nullable();
            $table->date('licence_expires_on')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable()->index();
            $table->timestampsTz();
        });

        Schema::create('check_documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('check_id')->constrained('checks')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('name', 150);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->string('path', 120);
            $table->timestampTz('created_at');
        });

        Schema::create('invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('role', 20);
            $table->jsonb('permissions');
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['invitations', 'check_documents', 'checks', 'memberships', 'agencies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
