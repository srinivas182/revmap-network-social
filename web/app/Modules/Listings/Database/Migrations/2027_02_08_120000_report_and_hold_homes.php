<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            // SRE took it off the site. A CRM that sends it again does not bring it back.
            $table->timestampTz('held_at')->nullable();
            $table->string('held_why', 300)->nullable();
        });

        Schema::create('listing_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('why', 20);
            $table->string('words', 1000)->nullable();
            // fine or held
            $table->string('decision', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['decided_at', 'listing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_reports');
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['held_at', 'held_why']));
    }
};
