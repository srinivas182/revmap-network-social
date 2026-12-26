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
            // The people of an agency belong to the agency. Someone without one has their own book.
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // Who looks after them. An agent sees only their own.
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('external_id', 80)->nullable();
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            // The last nine digits, so 0400 111 222 and +61 400 111 222 are the same person.
            $table->string('phone_key', 9)->nullable();
            $table->string('company', 120)->nullable();
            $table->string('address', 160)->nullable();
            $table->string('suburb', 80)->nullable();
            $table->string('state', 3)->nullable();
            $table->string('postcode', 4)->nullable();
            $table->jsonb('tags')->default('[]');
            // Month and day, such as 0412 for 12 April. We never keep how old someone is.
            $table->char('birthday', 4)->nullable();
            $table->date('bought_on')->nullable();
            $table->date('sold_on')->nullable();
            $table->date('appraised_on')->nullable();
            $table->date('last_on')->nullable();
            // What a buyer looks for: suburbs, most, beds
            $table->jsonb('wish')->nullable();
            // The home of theirs that we sell now.
            $table->unsignedBigInteger('listing_id')->nullable();
            // yes: said so. client: we work or worked for them. no: said no. ask: nobody knows, so nothing is sent.
            $table->string('agree', 6)->default('ask');
            $table->string('source', 6)->default('hand');
            // Details from a question that someone sent are not kept for ever.
            $table->timestampTz('until')->nullable();
            $table->timestampsTz();
            $table->index(['agency_id', 'agent_id']);
            $table->index(['user_id']);
            $table->index('birthday');
            $table->index('bought_on');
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
