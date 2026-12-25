<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adverts', function (Blueprint $table): void {
            // The same advert in many postcodes, bought and checked together.
            $table->char('campaign', 26)->nullable()->index();
            $table->string('offer', 80)->nullable();
            $table->date('offer_until')->nullable();
            $table->boolean('renews')->default(false);
            $table->foreignId('renews_of')->nullable()->unique()->constrained('adverts')->nullOnDelete();
            // What the person was told it costs. They never pay more than this.
            $table->integer('renew_price')->nullable();
            $table->timestampTz('renew_tried_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('adverts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('renews_of');
            $table->dropColumn(['campaign', 'offer', 'offer_until', 'renews', 'renew_price', 'renew_tried_at']);
        });
    }
};
