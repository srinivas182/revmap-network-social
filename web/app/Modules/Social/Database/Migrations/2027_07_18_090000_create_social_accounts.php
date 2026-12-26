<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A Facebook Page, an Instagram business account or a LinkedIn profile that a member connected.
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('place', 10);
            $table->string('external_id', 80);
            $table->string('name', 120);
            $table->text('token');
            $table->timestampTz('ends_at')->nullable();
            // It must be connected again before the next post.
            $table->timestampTz('broken_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'place', 'external_id']);
        });
        Schema::create('social_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('social_accounts')->nullOnDelete();
            $table->string('place', 10);
            $table->string('name', 120);
            $table->string('title', 160);
            $table->text('words');
            $table->string('link', 500);
            $table->text('picture');
            // One press makes one post, also when the page sends it twice.
            $table->string('key', 60);
            // waiting, sending, done or failed
            $table->string('state', 8)->default('waiting');
            $table->string('why', 200)->nullable();
            $table->string('address', 300)->nullable();
            $table->timestampTz('posted_at')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'account_id', 'key']);
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_accounts');
    }
};
