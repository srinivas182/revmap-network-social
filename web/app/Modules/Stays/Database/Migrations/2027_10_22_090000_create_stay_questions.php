<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What somebody asks the owner before they book. Nobody needs an account for it.
        Schema::create('stay_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('words', 500);
            $table->string('answer', 1000)->nullable();
            // The answer helps the next person too. The owner decides.
            $table->boolean('is_open')->default(false);
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampsTz();
            $table->index(['stay_id', 'answered_at']);
        });
        Schema::table('stays', function (Blueprint $table): void {
            // How far it is to the beach, the shops and so on, in the words of the owner.
            $table->jsonb('distances')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn('distances'));
        Schema::dropIfExists('stay_questions');
    }
};
