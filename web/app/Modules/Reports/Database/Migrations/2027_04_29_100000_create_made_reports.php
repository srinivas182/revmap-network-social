<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A report keeps the numbers of the day it was made, so a link never changes under someone.
        Schema::create('made_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 8);
            $table->string('title', 200);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->nullable()->constrained()->cascadeOnDelete();
            $table->jsonb('sheet');
            $table->string('token', 40)->nullable()->unique();
            $table->timestampTz('shared_until')->nullable();
            $table->unsignedInteger('opened')->default(0);
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['user_id', 'id']);
            $table->index(['agency_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('made_reports');
    }
};
