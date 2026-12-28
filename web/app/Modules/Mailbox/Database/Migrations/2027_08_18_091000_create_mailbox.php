<?php

declare(strict_types=1);

namespace App\Modules\Mailbox\Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mails', function (Blueprint $table): void {
            $table->id();
            // The first mail of the conversation. Empty for the first one itself.
            $table->foreignId('thread_id')->nullable()->constrained('mails')->nullOnDelete();
            $table->foreignId('from_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 150);
            $table->text('body');
            // Who a draft is for. Emptied when it is sent.
            $table->jsonb('drafted')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index('thread_id');
        });

        // One line for each person who has the mail, the sender too. Everyone keeps, moves and deletes only their own.
        Schema::create('mail_boxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // from, to, cc or bcc
            $table->string('part', 4);
            // inbox, sent, drafts, spam or trash
            $table->string('box', 6);
            $table->string('was', 6)->nullable();
            $table->boolean('is_star')->default(false);
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('moved_at')->nullable();
            $table->unique(['mail_id', 'user_id']);
            $table->index(['user_id', 'box', 'mail_id']);
        });

        Schema::create('mail_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_id')->constrained()->cascadeOnDelete();
            $table->string('path', 80);
            $table->string('name', 140);
            $table->string('mime', 40);
            $table->unsignedInteger('size');
        });

        Schema::create('mail_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('why', 10);
            $table->string('decision', 10)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['mail_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['mail_reports', 'mail_files', 'mail_boxes', 'mails'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
