<?php

declare(strict_types=1);

namespace App\Modules\Records\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What is in the home of somebody, for them alone: for an insurer one day, and for a listing when they sell.
        Schema::create('home_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_id')->unique()->constrained('property_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // sell, lease or keep
            $table->string('plan', 5)->default('keep');
            $table->unsignedBigInteger('price_from')->nullable();
            $table->unsignedBigInteger('price_to')->nullable();
            $table->unsignedInteger('house_m2')->nullable();
            $table->string('garden', 200)->nullable();
            $table->string('hot_water', 60)->nullable();
            $table->unsignedTinyInteger('hot_water_count')->nullable();
            $table->string('solar', 100)->nullable();
            $table->string('electricity', 300)->nullable();
            $table->string('gas', 300)->nullable();
            $table->jsonb('features')->default('[]');
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index('user_id');
        });

        Schema::create('record_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->constrained('home_records')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('name', 40)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->decimal('long_m', 6, 2)->nullable();
            $table->decimal('wide_m', 6, 2)->nullable();
            $table->decimal('area_m2', 7, 1)->nullable();
            $table->decimal('ceiling_m', 4, 2)->nullable();
            foreach (['floor', 'walls', 'ceiling', 'bench', 'heating', 'window_type', 'window_cover'] as $surface) {
                $table->string($surface, 60)->nullable();
            }
            $table->string('window_size', 60)->nullable();
            $table->boolean('window_locks')->nullable();
            $table->string('storage', 200)->nullable();
            // Lines of their own: a name and a value
            $table->jsonb('extras')->default('[]');
            $table->string('notes', 1000)->nullable();
            $table->timestampsTz();
            $table->index(['record_id', 'position']);
        });

        Schema::create('record_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->constrained('home_records')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('record_rooms')->cascadeOnDelete();
            $table->uuid('key')->unique();
            // photo, label or receipt
            $table->string('kind', 8)->default('photo');
            $table->string('name', 140)->nullable();
            $table->string('mime', 60);
            $table->string('path', 160);
            $table->string('small', 160)->nullable();
            $table->string('by', 80)->nullable();
            $table->timestampTz('created_at');
            $table->index(['record_id', 'room_id']);
        });

        Schema::create('record_things', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('record_id')->constrained('home_records')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('record_rooms')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('brand', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->string('power', 20)->nullable();
            // Both are encrypted: a serial number and a price are worth something to a thief.
            $table->text('serial')->nullable();
            $table->text('paid')->nullable();
            $table->date('bought_on')->nullable();
            $table->date('warranty_until')->nullable();
            // It stays with the home when they sell
            $table->boolean('stays')->default(true);
            $table->string('notes', 300)->nullable();
            // Where it is on the photo, in percent
            $table->foreignId('photo_id')->nullable()->constrained('record_photos')->nullOnDelete();
            $table->unsignedTinyInteger('spot_x')->nullable();
            $table->unsignedTinyInteger('spot_y')->nullable();
            $table->foreignId('label_id')->nullable()->constrained('record_photos')->nullOnDelete();
            $table->foreignId('receipt_id')->nullable()->constrained('record_photos')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['record_id', 'room_id']);
        });
    }

    public function down(): void
    {
        array_map(Schema::dropIfExists(...), ['record_things', 'record_photos', 'record_rooms', 'home_records']);
    }
};
