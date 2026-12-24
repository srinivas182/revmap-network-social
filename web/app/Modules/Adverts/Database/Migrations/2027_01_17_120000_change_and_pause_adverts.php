<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adverts', function (Blueprint $table): void {
            // New words or a new picture wait here while the old ones go on showing.
            $table->jsonb('change')->nullable();
            $table->boolean('is_resting')->default(false);
        });
    }
};
