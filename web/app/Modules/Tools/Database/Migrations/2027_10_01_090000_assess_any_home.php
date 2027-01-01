<?php

declare(strict_types=1);

namespace App\Modules\Tools\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A home that somebody looks at and that is not on SRE. Only its address, and what they typed: nothing is copied from another site.
        Schema::create('seen_homes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // In a shared folder the others see it too. Without one it is only theirs.
            $table->foreignId('folder_id')->nullable()->constrained('saved_folders')->nullOnDelete();
            // The same home, once it comes onto SRE
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->string('address', 190);
            // The address without commas and short words, so two ways of writing it are one home
            $table->string('plain', 190)->index();
            $table->string('suburb', 100);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->string('link', 500)->nullable();
            $table->string('price', 60)->nullable();
            $table->unsignedTinyInteger('beds')->nullable();
            $table->unsignedTinyInteger('baths')->nullable();
            $table->unsignedTinyInteger('cars')->nullable();
            $table->unsignedInteger('land')->nullable();
            $table->timestampsTz();
            $table->unique(['user_id', 'plain']);
            $table->index('folder_id');
        });

        Schema::table('home_checks', function (Blueprint $table): void {
            $table->foreignId('listing_id')->nullable()->change();
            $table->foreignId('seen_id')->nullable()->constrained('seen_homes')->cascadeOnDelete();
            $table->unique(['user_id', 'seen_id']);
        });
        DB::statement('alter table home_checks add constraint home_checks_one_home check ((listing_id is null) <> (seen_id is null))');

        // Good, okay and problem become four, three and two of five.
        DB::statement("update home_checks set items = (select coalesce(jsonb_object_agg(one.key, case one.value->>'mark' when 'good' then jsonb_set(one.value, '{mark}', '4') when 'okay' then jsonb_set(one.value, '{mark}', '3') when 'bad' then jsonb_set(one.value, '{mark}', '2') else one.value end), '{}'::jsonb) from jsonb_each(items) as one) where items <> '{}'::jsonb and jsonb_typeof(items) = 'object'");
        DB::statement("update home_checks set items = (items - 'neighbours') || jsonb_build_object('next', items->'neighbours') where jsonb_exists(items, 'neighbours')");
    }

    public function down(): void
    {
        DB::table('home_checks')->whereNull('listing_id')->delete();
        DB::statement('alter table home_checks drop constraint home_checks_one_home');
        Schema::table('home_checks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('seen_id');
        });
        Schema::dropIfExists('seen_homes');
    }
};
