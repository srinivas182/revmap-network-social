<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_files', function (Blueprint $table): void {
            $table->id();
            // sales: one line for each sale. middles: the middle price of each suburb.
            $table->string('what', 8);
            $table->string('kind', 12)->nullable();
            $table->string('state', 3);
            $table->string('publisher', 120);
            $table->string('licence', 120);
            $table->string('link', 300);
            $table->string('name', 200);
            $table->string('status', 8)->default('reading');
            $table->string('problem', 300)->nullable();
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->date('first_on')->nullable();
            $table->date('last_on')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('market_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')->nullable()->constrained('market_files')->cascadeOnDelete();
            // A sale on Social Real Estate that the agent shows to everyone.
            $table->unsignedBigInteger('listing_id')->nullable()->unique();
            $table->string('ref', 100)->nullable();
            // The same sale can come from an agent and from the government.
            $table->string('same', 120)->nullable();
            $table->string('address', 200);
            $table->string('suburb', 100);
            $table->string('state', 3);
            $table->char('postcode', 4);
            $table->string('kind', 12);
            $table->bigInteger('price');
            $table->date('sold_on');
            $table->bigInteger('land')->nullable();
            $table->smallInteger('beds')->nullable();
            $table->smallInteger('baths')->nullable();
            $table->smallInteger('cars')->nullable();
            $table->timestampTz('hidden_at')->nullable();
            $table->unique(['state', 'ref']);
            $table->index(['suburb', 'kind', 'sold_on']);
        });

        Schema::create('market_middles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')->constrained('market_files')->cascadeOnDelete();
            $table->string('suburb', 100);
            $table->string('kind', 12);
            $table->string('span', 7);
            $table->date('ends_on');
            $table->bigInteger('price');
            $table->unique(['suburb', 'kind', 'span', 'ends_on']);
        });

        // What an owner told us about their own home. Only they see it.
        Schema::create('market_homes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->jsonb('facts');
            $table->jsonb('left_out');
            $table->timestampsTz();
        });

        Schema::create('market_doubts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('market_sales')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('words', 500);
            $table->string('decision', 6)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at');
        });

        // How close our ranges were to homes that really sold.
        Schema::create('market_tests', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('state', 3);
            $table->unsignedInteger('tried');
            $table->unsignedInteger('given');
            $table->unsignedInteger('inside');
            $table->unsignedInteger('close');
            $table->decimal('off', 5, 1);
            $table->unique(['day', 'state']);
        });
    }

    public function down(): void
    {
        foreach (['market_tests', 'market_doubts', 'market_homes', 'market_middles', 'market_sales', 'market_files'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
