<?php

declare(strict_types=1);

namespace App\Modules\Adverts\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adverts', function (Blueprint $table): void {
            // In cents, with GST: what this advert really cost, after any discount.
            $table->unsignedInteger('paid')->nullable();
            // Every open advert asks for a quote, and the website is not offered.
            $table->boolean('quote_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('adverts', fn (Blueprint $table) => $table->dropColumn(['paid', 'quote_only']));
    }
};
