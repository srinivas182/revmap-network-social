<?php

declare(strict_types=1);

namespace App\Modules\Listings\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the CRM says, while the home waits here as a draft for a package.
        Schema::table('listings', fn (Blueprint $table) => $table->string('crm_status', 20)->nullable());
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn('crm_status'));
    }
};
