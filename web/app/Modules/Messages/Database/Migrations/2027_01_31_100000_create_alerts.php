<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            // The same news about the same thing has the same key, so nobody hears it twice.
            $table->string('key', 120);
            $table->string('title', 160);
            $table->string('words', 300)->nullable();
            $table->string('link', 200);
            // When an email or a text still has to go. Quiet hours can hold one and not the other.
            $table->timestampTz('email_at')->nullable();
            $table->timestampTz('text_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['user_id', 'key']);
            $table->index(['user_id', 'read_at', 'id']);
            $table->index('email_at');
            $table->index('text_at');
        });

        Schema::create('alert_choices', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('email')->default('{}');
            $table->jsonb('text')->default('{}');
            $table->char('quiet_from', 5)->default('21:00');
            $table->char('quiet_to', 5)->default('07:00');
            $table->boolean('quiet_emails')->default(false);
            $table->string('zone', 40)->default('Australia/Melbourne');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_choices');
        Schema::dropIfExists('alerts');
    }
};
