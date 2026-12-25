<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row for the same thing in the same minute, so an attack cannot fill the disk.
        Schema::create('security_signs', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('minute')->index();
            $table->string('what', 20);
            $table->string('address', 45)->default('');
            $table->string('who', 40)->default('');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('times')->default(1);
            $table->jsonb('detail')->nullable();
            $table->boolean('is_drill')->default(false);
            $table->unique(['minute', 'what', 'address', 'who', 'is_drill']);
        });

        Schema::create('security_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->index();
            $table->string('level', 10);
            $table->string('title');
            $table->text('words');
            $table->text('advice');
            $table->string('address', 45)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('state', 10)->default('new');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->boolean('is_drill')->default(false);
            $table->timestamp('first_at');
            $table->timestamp('last_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('closed_addresses', function (Blueprint $table): void {
            $table->string('address', 45)->primary();
            $table->timestamp('until');
            $table->string('reason', 200);
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('breach_cases', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->timestamp('known_at');
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('steps');
            $table->boolean('is_drill')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['breach_cases', 'closed_addresses', 'security_alerts', 'security_signs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
