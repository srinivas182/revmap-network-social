<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The address of our own calendar of this home. Who has it can read which nights are taken, and nothing else.
        Schema::table('stays', function (Blueprint $table): void {
            $table->string('calendar_key', 40)->nullable()->unique();
        });

        // Calendars from other sites. Their address is a secret of the owner, so it is locked.
        Schema::create('stay_calendars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->text('url');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('problem', 200)->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
            $table->index('read_at');
        });

        // Nights that are taken, from the first night up to the day of leaving.
        Schema::create('stay_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->foreignId('calendar_id')->nullable()->constrained('stay_calendars')->cascadeOnDelete();
            $table->date('starts');
            $table->date('ends');
            $table->timestamp('created_at')->nullable();
            $table->index(['stay_id', 'ends', 'starts']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_blocks');
        Schema::dropIfExists('stay_calendars');
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn('calendar_key'));
    }
};
