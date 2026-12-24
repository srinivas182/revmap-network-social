<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('address', 160)->nullable();
            $table->timestampsTz();
            $table->unique(['agency_id', 'name']);
        });

        Schema::table('memberships', function (Blueprint $table): void {
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pays', 6)->default('agency');
            $table->date('leaves_on')->nullable()->index();
            $table->foreignId('heir_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('invitations', function (Blueprint $table): void {
            $table->foreignId('office_id')->nullable()->constrained()->nullOnDelete();
            $table->string('pays', 6)->default('agency');
        });
    }
};
