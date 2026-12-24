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
        Schema::create('feature_switches', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->string('audience', 20);
            $table->timestampsTz();
        });

        Schema::create('settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->jsonb('value');
            $table->timestampTz('updated_at');
        });

        Schema::create('audit_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 80)->index();
            $table->string('subject', 120)->index();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->string('reason', 300)->nullable();
            $table->ipAddress()->nullable();
            $table->timestampTz('created_at')->index();
        });

        Schema::create('event_log', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 80)->index();
            $table->jsonb('payload');
            $table->timestampTz('created_at')->index();
        });

        Schema::create('event_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('event_id')->constrained('event_log')->cascadeOnDelete();
            $table->string('module', 40);
            $table->string('listener', 200);
            $table->string('status', 10);
            $table->string('error', 500)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('finished_at')->nullable();
            $table->unique(['event_id', 'listener']);
            $table->index(['status', 'created_at']);
        });

        // History must stay true, even for someone with database access through the app.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION refuse_audit_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_log entries cannot be changed or deleted';
            END $$;
            CREATE TRIGGER audit_log_is_permanent BEFORE UPDATE OR DELETE ON audit_log
                FOR EACH ROW EXECUTE FUNCTION refuse_audit_change();
            CREATE TRIGGER audit_log_is_never_emptied BEFORE TRUNCATE ON audit_log
                FOR EACH STATEMENT EXECUTE FUNCTION refuse_audit_change();
            SQL);
    }

    public function down(): void
    {
        foreach (['event_deliveries', 'event_log', 'audit_log', 'settings', 'feature_switches'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS refuse_audit_change()');
    }
};
