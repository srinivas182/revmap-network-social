<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The folder that SRE made for one home, with its papers. A folder that somebody made has no home here.
        Schema::table('saved_folders', function (Blueprint $table): void {
            $table->unsignedBigInteger('home_id')->nullable();
            $table->unique(['user_id', 'home_id']);
        });
        // Which paper of the agent this copy is, so asking twice brings no second copy.
        Schema::table('saved_folder_files', fn (Blueprint $table) => $table->string('source', 40)->nullable());
    }

    public function down(): void
    {
        Schema::table('saved_folder_files', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('saved_folders', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'home_id']);
            $table->dropColumn('home_id');
        });
    }
};
