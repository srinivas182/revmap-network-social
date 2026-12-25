<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use Illuminate\Support\Facades\DB;

/** The kinds of moments that a member switched off. */
final class Choices
{
    /** @return list<string> */
    public static function off(int $userId): array
    {
        $off = json_decode((string) (DB::table('moment_choices')->where('user_id', $userId)->value('off') ?? '[]'), true);

        return is_array($off) ? array_values(array_filter($off, is_string(...))) : [];
    }

    /** @param list<string> $off */
    public static function keep(int $userId, array $off): void
    {
        DB::table('moment_choices')->upsert([['user_id' => $userId, 'off' => json_encode(array_values(array_unique($off))), 'updated_at' => now()]], ['user_id'], ['off', 'updated_at']);
        // What waits of these kinds is not shown any more.
        Moment::query()->where('user_id', $userId)->whereIn('kind', $off)->whereNull('seen_at')->update(['seen_at' => now()]);
    }
}
