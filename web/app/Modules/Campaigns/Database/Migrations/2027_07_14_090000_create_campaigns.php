<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One for each campaign that an agency, an agent in it, or someone alone ever switched.
        Schema::create('campaign_switches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('campaign', 20);
            $table->boolean('is_on')->default(false);
            $table->string('own', 200)->nullable();
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('turned_on_at')->nullable();
            $table->timestampsTz();
            $table->unique(['agency_id', 'user_id', 'campaign'])->nullsNotDistinct();
            $table->index('is_on');
        });
        // The name and address that people see. Without a row we make them from the profile.
        Schema::create('campaign_names', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('from_name', 60)->nullable();
            $table->string('reply_to', 190)->nullable();
            $table->timestampsTz();
            $table->unique(['agency_id', 'user_id'])->nullsNotDistinct();
        });
        Schema::create('campaign_sends', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 24);
            $table->string('campaign', 20);
            $table->string('occasion', 80);
            // A mark of the address, so nobody gets it twice. The address itself is not kept here.
            $table->char('person', 64);
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('token', 40)->unique();
            $table->string('link', 500)->nullable();
            $table->timestampTz('sent_at');
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('clicked_at')->nullable();
            $table->unique(['scope', 'campaign', 'person', 'occasion']);
            $table->index(['scope', 'sent_at']);
            $table->index(['scope', 'person', 'sent_at']);
        });
        // Who wants no campaigns from an agency any more. It stays when the contact goes and comes back with the next file.
        Schema::create('campaign_stops', function (Blueprint $table): void {
            $table->string('scope', 24);
            $table->char('person', 64);
            $table->timestampTz('created_at');
            $table->primary(['scope', 'person']);
        });
    }

    public function down(): void
    {
        foreach (['campaign_stops', 'campaign_sends', 'campaign_names', 'campaign_switches'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
