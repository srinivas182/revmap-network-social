<?php

declare(strict_types=1);

namespace App\Modules\Referrals\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An agent who is not on SRE yet: name, email and phone. They get an invitation.
        Schema::table('referrals', fn (Blueprint $table) => $table->jsonb('invited')->nullable());

        // An agent who said no, or did not answer in time. The lead itself goes on to somebody else.
        Schema::create('referral_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->index()->constrained('users')->cascadeOnDelete();
            $table->string('answer', 10);
            $table->timestampTz('created_at');
        });

        // What an agent pays for a seller who is sent to them, in hundredths of a percent of the sold price.
        Schema::create('referral_values', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('least')->nullable();
            $table->unsignedSmallInteger('rate')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_values');
        Schema::dropIfExists('referral_answers');
        Schema::table('referrals', fn (Blueprint $table) => $table->dropColumn('invited'));
    }
};
