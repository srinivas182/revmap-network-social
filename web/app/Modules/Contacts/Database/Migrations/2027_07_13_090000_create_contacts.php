<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            // Who added them. Null when that account is gone and the agency keeps them.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // With an agency, everyone there who may see leads sees them. Without, only who added them.
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            // The last nine digits, so 0400 111 222 and +61 400 111 222 are the same person.
            $table->string('phone_key', 9)->nullable();
            $table->string('company', 120)->nullable();
            $table->string('kind', 12)->default('other');
            $table->boolean('is_star')->default(false);
            // hand, file or lead
            $table->string('source', 6)->default('hand');
            // Details from a question that someone sent are not kept for ever.
            $table->timestampTz('until')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'name']);
            $table->index(['agency_id', 'name']);
            $table->index('until');
        });
        Schema::create('contact_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('words');
            $table->timestampTz('created_at');
            $table->index(['contact_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_notes');
        Schema::dropIfExists('contacts');
    }
};
