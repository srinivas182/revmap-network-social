<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payers', function (Blueprint $table): void {
            // In cents. Null means they pay for each home at once.
            $table->unsignedInteger('monthly_limit')->nullable();
            $table->date('monthly_on')->nullable();
        });

        // Where it was bought. An agent who pays with their own money still buys for the agency.
        Schema::table('bills', fn (Blueprint $table) => $table->foreignId('agency_id')->nullable()->constrained()->nullOnDelete());

        Schema::table('fee_parts', function (Blueprint $table): void {
            $table->boolean('is_first')->default(false);
            $table->timestampTz('told_at')->nullable();
        });

        DB::statement('update bills set agency_id = payers.agency_id from payers where payers.id = bills.payer_id');
    }
};
