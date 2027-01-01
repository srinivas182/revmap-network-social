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
        // Card payments into the owner's own Stripe account. We keep only what is needed to ask Stripe and to give money back.
        Schema::create('stay_trip_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_trip_id')->constrained()->cascadeOnDelete();
            $table->string('session', 120)->unique();
            $table->unsignedInteger('cents');
            $table->unsignedInteger('back')->default(0);
            // open or paid
            $table->string('status', 10);
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::table('stay_trips', function (Blueprint $table): void {
            // A question to stay longer: the nights after the trip that it belongs to.
            $table->foreignId('extends_id')->nullable()->constrained('stay_trips')->cascadeOnDelete();
            $table->boolean('ended_by_owner')->default(false);
        });

        DB::statement("insert into stay_trip_payments (stay_trip_id, session, cents, status, created_at, updated_at) select id, session, paid, 'paid', created_at, updated_at from stay_trips where paid is not null and session is not null");
    }

    public function down(): void
    {
        Schema::table('stay_trips', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('extends_id');
            $table->dropColumn('ended_by_owner');
        });
        Schema::dropIfExists('stay_trip_payments');
    }
};
