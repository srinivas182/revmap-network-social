<?php

declare(strict_types=1);

namespace App\Platform\Answers;

use Illuminate\Support\Facades\DB;

/** Finds the texts that fit a question. It compares the stems of words, so "refunds" finds "refund". */
final class Best
{
    /** At least half of the words that matter must be in the text. Less is a guess. */
    private const ENOUGH = 0.5;

    /**
     * @param  list<Fact>  $facts
     * @return list<Fact> the best first, and only those that really fit
     */
    public static function of(string $question, array $facts, int $most): array
    {
        if ($facts === []) {
            return [];
        }

        $rows = DB::select(<<<'SQL'
            with asked as (select tsvector_to_array(to_tsvector('english', ?)) as words)
            select t.place, coalesce(cardinality(asked.words), 0) as total,
                (select count(*) from unnest(asked.words) w where w = any(tsvector_to_array(to_tsvector('english', t.title || ' ' || t.body)))) as hits,
                (select count(*) from unnest(asked.words) w where w = any(tsvector_to_array(to_tsvector('english', t.title)))) as named
            from asked, jsonb_to_recordset(?::jsonb) as t(place int, title text, body text)
            SQL, [$question, json_encode(array_map(fn (int $place, Fact $one): array => ['place' => $place, 'title' => $one->title, 'body' => $one->words], array_keys($facts), $facts), JSON_THROW_ON_ERROR)]);
        $scores = [];

        foreach ($rows as $row) {
            // Exactly half is enough only with a word in the title. "Do you take bitcoin?" must not find a page about taking money.
            if ($row->total > 0 && ($row->hits / $row->total > self::ENOUGH && $row->total > 1 || $row->hits / $row->total >= self::ENOUGH && $row->named > 0)) {
                $scores[$row->place] = $row->hits / $row->total + $row->named / $row->total;
            }
        }

        arsort($scores);

        return array_map(fn (int $place): Fact => $facts[$place], array_slice(array_keys($scores), 0, $most));
    }
}
