<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the person who opened it found the link: whatsapp, facebook, message, email or qr. Empty when the link does not say it.
        Schema::table('share_visits', fn (Blueprint $table) => $table->string('place', 10)->nullable());

        // Which link brought a new member.
        Schema::create('share_joins', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('link_id')->constrained('share_links')->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->index('link_id');
        });

        // A film is made once for the same words, photos and link, and goes after some days.
        Schema::create('share_reels', function (Blueprint $table): void {
            $table->id();
            $table->char('mark', 64)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            // making, ready or failed
            $table->string('state', 10)->default('making');
            $table->string('place', 2)->nullable();
            $table->string('path', 120)->nullable();
            $table->timestampTz('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('share_reels');
        Schema::dropIfExists('share_joins');
        Schema::table('share_visits', fn (Blueprint $table) => $table->dropColumn('place'));
    }
};
