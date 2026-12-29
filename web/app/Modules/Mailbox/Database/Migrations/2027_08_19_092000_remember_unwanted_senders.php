<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Someone who put a mail in Spam does not want the next one in the Inbox either. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_unwanted', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->primary(['user_id', 'from_id']);
            $table->index('from_id');
        });
        // What lies in Spam today counts too.
        DB::statement("insert into mail_unwanted (user_id, from_id, created_at) select distinct mail_boxes.user_id, from_id, now() from mail_boxes join mails on mails.id = mail_id where box = 'spam' and part <> 'from' and from_id is not null");
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_unwanted');
    }
};
