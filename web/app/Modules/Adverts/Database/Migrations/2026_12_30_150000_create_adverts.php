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
        Schema::create('adverts', function (Blueprint $table): void {
            $table->id();
            // Empty for an advert that SRE added by hand.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('spot');
            $table->char('postcode', 4);
            // The kind of business. One kind shows only once on a page.
            $table->string('category', 40);
            $table->string('business', 80);
            $table->string('title', 80);
            $table->string('words', 160)->nullable();
            $table->string('website', 300)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('licence', 40)->nullable();
            $table->jsonb('picture')->nullable();
            // waiting, live or refused
            $table->string('status', 10)->default('waiting');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampTz('paused_at')->nullable();
            $table->timestampsTz();
            $table->index(['postcode', 'status', 'spot']);
        });

        // Views and clicks are added up by day. Nothing about the visitor is kept.
        Schema::create('advert_days', function (Blueprint $table): void {
            $table->foreignId('advert_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->primary(['advert_id', 'day']);
        });

        // A pause for a spot, a postcode, or both. The days are given back to every advert it stopped.
        Schema::create('advert_pauses', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('spot')->nullable();
            $table->char('postcode', 4)->nullable();
            $table->string('reason', 300);
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['advert_pauses', 'advert_days', 'adverts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
