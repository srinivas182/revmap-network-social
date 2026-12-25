<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

/** What comes first. Every score says why, in words, so nobody has to believe a number. */
final class Score
{
    private const BASE = ['critical' => 90, 'high' => 65, 'medium' => 40, 'low' => 15];

    private const HELPS = [1 => ['helps a little', 13], 2 => ['helps', 27], 3 => ['helps a lot', 40]];

    private const WORK = [1 => ['little work', 20], 2 => ['some work', 10], 3 => ['a lot of work', 0]];

    /** @return array{score: int, why: string, level: string} */
    public static function idea(int $people, int $helps, int $work): array
    {
        $asked = min(40, $people * 8);
        [$helpWords, $helpPoints] = self::HELPS[$helps];
        [$workWords, $workPoints] = self::WORK[$work];
        $score = $asked + $helpPoints + $workPoints;

        return ['score' => $score, 'why' => ($people === 1 ? '1 person asked' : "{$people} people asked")." ({$asked} of 40), {$helpWords} ({$helpPoints} of 40), {$workWords} ({$workPoints} of 20)", 'level' => $score >= 65 ? 'high' : ($score >= 40 ? 'medium' : 'low')];
    }

    /** @return array{score: int, why: string, level: string} */
    public static function issue(string $severity, int $people): array
    {
        $more = min(10, ($people - 1) * 2);

        return ['score' => self::BASE[$severity] + $more, 'why' => Idea::SEVERITIES[$severity].' ('.self::BASE[$severity].')'.($more > 0 ? ", {$people} people told us (+{$more})" : ''), 'level' => $severity];
    }

    /**
     * Our first guess, with its reason. A person at SRE decides.
     *
     * @return array{severity: string, why: string}
     */
    public static function guess(Idea $idea): array
    {
        $text = mb_strtolower("{$idea->title} {$idea->words}");
        $page = mb_strtolower((string) $idea->page);

        return match (true) {
            $idea->isPrivate() => ['severity' => 'critical', 'why' => 'It is about security.'],
            preg_match('~^/(billing|wallet|payout|offers?|login|join|admin/(money|payouts|ledger))~', $page) === 1 || preg_match('/charged twice|wrong amount|paid twice|cannot (sign|log) in|can.t (sign|log) in|lost (my|all)|someone else.s/', $text) === 1 => ['severity' => 'high', 'why' => 'It is about money, signing in or lost work.'],
            preg_match('/does not (work|open|load)|doesn.t (work|open|load)|cannot|can.t|error|blank|stopped/', $text) === 1 => ['severity' => 'medium', 'why' => 'Something does not work.'],
            default => ['severity' => 'low', 'why' => 'Nothing says that people are stopped.'],
        };
    }
}
