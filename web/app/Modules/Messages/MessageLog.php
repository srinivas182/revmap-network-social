<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use Illuminate\Support\Facades\DB;

/** Remembers that a message was sent, never what it said or the full address. */
final class MessageLog
{
    public function add(string $kind, string $to, string $subject, string $status, ?string $error = null): void
    {
        DB::table('message_log')->insert([
            'kind' => $kind,
            'sent_to' => self::hide($to),
            'subject' => mb_substr($subject, 0, 150),
            'status' => $status,
            'error' => $error === null ? null : mb_substr($error, 0, 300),
            'created_at' => now(),
        ]);
    }

    public static function hide(string $to): string
    {
        return str_contains($to, '@')
            ? mb_substr($to, 0, 1).'***@'.substr(strrchr($to, '@') ?: '@', 1)
            : '*** '.substr($to, -3);
    }
}
