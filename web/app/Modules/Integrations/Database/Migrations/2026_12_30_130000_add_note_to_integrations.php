<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the service last did, such as "Loaded 3,914,000 addresses".
        Schema::table('integrations', fn (Blueprint $table) => $table->string('note', 300)->nullable());
    }

    public function down(): void
    {
        Schema::table('integrations', fn (Blueprint $table) => $table->dropColumn('note'));
    }
};
