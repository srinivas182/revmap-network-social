<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nobody earned the bonus for sharing. The seller of the home says which community group gets it.
        Schema::create('gift_asks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id')->index();
            $table->string('token', 40)->unique();
            $table->string('email', 190)->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('wish', 200)->nullable();
            $table->string('name', 80)->nullable();
            $table->boolean('by_phone')->default(false);
            $table->timestampTz('asked_at')->nullable();
            $table->unsignedSmallInteger('reminders')->default(0);
            $table->timestampTz('chosen_at')->nullable();
            $table->timestampTz('given_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_asks');
    }
};
