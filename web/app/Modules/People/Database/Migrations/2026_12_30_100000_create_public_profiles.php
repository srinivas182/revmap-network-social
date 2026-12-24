<?php

declare(strict_types=1);

namespace App\Modules\People\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the public sees. Sign-in emails and private mobiles are never copied here.
        Schema::create('agent_profiles', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('photo')->nullable();
            $table->string('headline', 120)->nullable();
            $table->text('about')->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_shown')->default(true);
            $table->timestampsTz();
        });

        Schema::create('agency_profiles', function (Blueprint $table): void {
            $table->foreignId('agency_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('logo')->nullable();
            // The strip behind the logo on every card and property page.
            $table->char('colour', 7)->nullable();
            $table->text('about')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('website', 200)->nullable();
            $table->string('address', 160)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_profiles');
        Schema::dropIfExists('agent_profiles');
    }
};
