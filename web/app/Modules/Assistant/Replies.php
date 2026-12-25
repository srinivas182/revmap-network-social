<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Answers\Best;
use App\Platform\Answers\Fact;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Answers that an agent gave once, for everyone who asks the same later. */
final class Replies
{
    /** Most of the words of the question must be in the old one. Less, and it was another question. */
    private const SAME = 0.75;

    /** @return list<Fact> */
    public static function about(Where $where): array
    {
        if ($where->home === null && $where->page === null) {
            return [];
        }

        $rows = DB::table('assistant_replies')->join('users', 'users.id', '=', 'user_id')
            ->when($where->home !== null, fn (Builder $query) => $query->where('home_id', $where->home), fn (Builder $query) => $query->whereNull('home_id')->where('user_id', $where->page))
            ->orderByDesc('assistant_replies.id')->limit(100)->get(['question', 'answer', 'users.name', 'user_id']);

        return array_values($rows->map(fn (stdClass $one): Fact => new Fact((string) $one->question, (string) $one->answer, $where->home !== null ? "/property/{$where->home}" : '/agent/'.Str::slug($one->name)."-{$one->user_id}"))->all());
    }

    /** @param list<Fact> $facts */
    public static function same(string $question, array $facts): ?Fact
    {
        return Best::of($question, $facts, 1, self::SAME)[0] ?? null;
    }
}
