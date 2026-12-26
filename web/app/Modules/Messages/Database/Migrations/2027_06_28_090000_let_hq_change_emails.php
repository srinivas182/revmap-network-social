<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_editions', function (Blueprint $table): void {
            $table->id();
            // An email of the platform, such as leads.new. Null: SRE wrote this email itself.
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 80);
            $table->string('subject', 160);
            $table->jsonb('blocks');
            // The version before the last save, for one step back.
            $table->jsonb('was')->nullable();
            $table->boolean('is_on')->default(true);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('letter_sends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('edition_id')->constrained('letter_editions')->cascadeOnDelete();
            $table->string('role', 20);
            $table->unsignedInteger('total');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('letter_sends');
        Schema::dropIfExists('letter_editions');
    }
};
