<?php

declare(strict_types=1);

namespace App\Modules\Feeds\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feed_connections', function (Blueprint $table): void {
            // The private link, encrypted, so an agency can copy it again.
            $table->text('token')->nullable();
            $table->timestampTz('first_received_at')->nullable();
            // Some CRMs take the request only from us. Asked by the agency, then done by SRE.
            $table->timestampTz('asked_at')->nullable();
            $table->timestampTz('ready_at')->nullable();
            // The CRM's own number for this agency, used by the nightly compare.
            $table->string('account', 60)->nullable();
            $table->jsonb('compared')->nullable();
            // The usual longest wait between updates, so "quiet" means quiet for this agency.
            $table->unsignedSmallInteger('usual_hours')->nullable();
            $table->string('alert', 10)->nullable();
            $table->timestampTz('alert_at')->nullable();
        });

        Schema::table('feed_items', fn (Blueprint $table) => $table->index(['connection_id', 'created_at']));

        // One thing a CRM wrote that we cannot place. Answered once, then remembered.
        Schema::create('feed_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('connection_id')->constrained('feed_connections')->cascadeOnDelete();
            // type, status or agent
            $table->string('kind', 10);
            $table->string('key', 160);
            $table->string('asked', 160);
            $table->string('answer', 60)->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampsTz();
            $table->unique(['connection_id', 'kind', 'key']);
        });

        Schema::create('feed_question_listings', function (Blueprint $table): void {
            $table->foreignId('question_id')->constrained('feed_questions')->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->primary(['question_id', 'external_id']);
        });

        // An agency that waits for a CRM we have not opened yet.
        Schema::create('feed_wishes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('crm', 30);
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['agency_id', 'crm']);
        });
    }

    public function down(): void
    {
        foreach (['feed_wishes', 'feed_question_listings', 'feed_questions'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('feed_items', fn (Blueprint $table) => $table->dropIndex(['connection_id', 'created_at']));
        Schema::table('feed_connections', fn (Blueprint $table) => $table->dropColumn(['token', 'first_received_at', 'asked_at', 'ready_at', 'account', 'compared', 'usual_hours', 'alert', 'alert_at']));
    }
};
