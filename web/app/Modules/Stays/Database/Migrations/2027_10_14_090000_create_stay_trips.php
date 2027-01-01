<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How to get there and get in, for guests whose booking the owner confirmed. Locked.
        Schema::table('stays', function (Blueprint $table): void {
            $table->text('guide')->nullable();
        });

        // A guest says that they booked, and the owner says yes. SRE books nothing and holds no money.
        Schema::create('stay_trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stay_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('users')->cascadeOnDelete();
            $table->date('arrive');
            $table->date('leave');
            $table->unsignedSmallInteger('guests');
            $table->unsignedInteger('total')->nullable();
            // paying, asked, confirmed, refused or cancelled
            $table->string('status', 10);
            $table->string('words', 300)->nullable();
            $table->unsignedSmallInteger('terms');
            $table->unsignedBigInteger('thread_id')->nullable();
            // The page of the owner's own Stripe account where the guest pays.
            $table->string('session', 120)->nullable()->unique();
            $table->unsignedInteger('paid')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('asked_again_at')->nullable();
            $table->timestamp('told_way_at')->nullable();
            $table->timestamps();
            $table->index(['guest_id', 'arrive']);
            $table->index(['stay_id', 'status', 'arrive']);
            $table->index(['status', 'created_at']);
        });

        Schema::table('stay_blocks', function (Blueprint $table): void {
            $table->foreignId('trip_id')->nullable()->constrained('stay_trips')->cascadeOnDelete();
        });

        Schema::create('stay_accounts', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('stripe_id', 60)->unique();
            $table->boolean('is_ready')->default(false);
            $table->timestamp('looked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('stay_blocks', fn (Blueprint $table) => $table->dropConstrainedForeignId('trip_id'));
        Schema::dropIfExists('stay_accounts');
        Schema::dropIfExists('stay_trips');
        Schema::table('stays', fn (Blueprint $table) => $table->dropColumn('guide'));
    }
};
