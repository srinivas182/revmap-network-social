<?php

declare(strict_types=1);

namespace App\Modules\Messages\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_log', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('sent_to', 150);
            $table->string('subject', 150);
            $table->string('status', 10);
            $table->string('error', 300)->nullable();
            $table->timestampTz('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_log');
    }
};
