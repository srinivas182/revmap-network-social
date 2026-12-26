<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Starts a workflow once for each piece of news, when its conditions fit. */
final readonly class Start
{
    /** More than this in one day is a mistake, not work. */
    public const MOST_A_DAY = 200;

    public function __construct(private Features $features) {}

    /** @param array{title: string, link: string, key?: string, kind?: string} $facts */
    public function run(Workflow $flow, string $source, array $facts, ?int $about): ?Run
    {
        if (! $flow->is_on || ! $this->features->enabled('module.workflows', $flow->user) || ! self::fits($flow->checks, $facts['title'], CarbonImmutable::now('Australia/Melbourne'))) {
            return null;
        }

        if ($flow->runs()->where('created_at', '>=', now()->subDay())->count() >= self::MOST_A_DAY) {
            $flow->update(['is_on' => false, 'why_off' => 'It ran '.self::MOST_A_DAY.' times in one day, so we stopped it. Add a condition, and switch it on again.']);

            return null;
        }

        $isNew = DB::table('workflow_runs')->insertOrIgnore(['workflow_id' => $flow->id, 'source' => mb_substr($source, 0, 190), 'about_id' => $about, 'facts' => json_encode($facts), 'log' => '[]', 'created_at' => now()]) === 1;

        if (! $isNew) {
            return null;
        }

        $run = Run::query()->where(['workflow_id' => $flow->id, 'source' => mb_substr($source, 0, 190)])->firstOrFail();
        DoRun::dispatch($run->id)->afterCommit();

        return $run;
    }

    /** @param list<array<string, mixed>> $checks */
    public static function fits(array $checks, string $title, CarbonImmutable $now): bool
    {
        foreach ($checks as $one) {
            $ok = match ($one['what']) {
                'words' => (mb_stripos($title, (string) $one['value']) !== false) === ($one['is'] === 'has'),
                'hours' => self::within($now->format('H:i'), (string) $one['from'], (string) $one['to']) === ($one['is'] === 'in'),
                'days' => $now->isWeekend() === ($one['is'] === 'weekend'),
                default => true,
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** From 18:00 to 08:00 goes over midnight. */
    private static function within(string $now, string $from, string $to): bool
    {
        return $from < $to ? $now >= $from && $now < $to : $now >= $from || $now < $to;
    }
}
