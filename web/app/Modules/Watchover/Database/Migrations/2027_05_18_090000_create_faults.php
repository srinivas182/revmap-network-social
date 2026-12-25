<?php

declare(strict_types=1);

namespace App\Modules\Watchover\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faults', function (Blueprint $table): void {
            $table->id();
            // The same fault has the same print, also after small changes to the code.
            $table->char('print', 32)->unique();
            // server, job, slow, browser or app
            $table->string('place', 7);
            $table->string('title', 200);
            $table->string('page', 250)->nullable();
            $table->jsonb('trace');
            $table->string('version', 60);
            $table->unsignedInteger('times')->default(0);
            $table->unsignedInteger('people')->default(0);
            $table->unsignedBigInteger('idea_id')->nullable()->index();
            $table->timestampTz('first_at');
            $table->timestampTz('last_at')->index();
        });

        Schema::create('fault_hours', function (Blueprint $table): void {
            $table->foreignId('fault_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('hour');
            $table->unsignedInteger('times')->default(0);
            $table->primary(['fault_id', 'hour']);
            $table->index('hour');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fault_hours');
        Schema::dropIfExists('faults');
    }
};
