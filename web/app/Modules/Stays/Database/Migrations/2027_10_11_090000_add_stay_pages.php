<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roughly where the home is, some hundred metres off. The exact place is never kept.
        Schema::table('stays', function (Blueprint $table): void {
            $table->decimal('near_lat', 8, 4)->nullable();
            $table->decimal('near_lng', 8, 4)->nullable();
        });

        // How many people looked, and how many went on to the owner. Numbers for each day, and no names.
        Schema::create('stay_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('seen')->default(0);
            $table->unsignedInteger('went')->default(0);
            $table->unique(['stay_id', 'day']);
        });

        Schema::create('stay_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('why', 20);
            $table->string('words', 1000)->nullable();
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['done_at', 'stay_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_reports');
        Schema::dropIfExists('stay_days');
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn(['near_lat', 'near_lng']));
    }
};
