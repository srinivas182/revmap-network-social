<?php

declare(strict_types=1);

namespace App\Modules\Health;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Counts requests, errors and speed in five-minute groups. Counting happens in
 * memory (Valkey), so a busy page never writes to the main database.
 */
final class RequestMetrics
{
    public const LIMITS = [50, 100, 200, 300, 500, 1000, 2000, 5000];

    private const GROUPS = 'metrics:groups';

    private const SECONDS = 300;

    public function record(int $ms, bool $error): void
    {
        $group = intdiv(now()->getTimestamp(), self::SECONDS) * self::SECONDS;
        $key = "metrics:requests:{$group}";

        Redis::pipeline(function ($pipe) use ($key, $group, $ms, $error): void {
            $pipe->hincrby($key, 'requests', 1);
            $pipe->hincrby($key, 'errors', $error ? 1 : 0);
            $pipe->hincrby($key, 'to:'.$this->limitFor($ms), 1);
            $pipe->expire($key, 86400);
            $pipe->sadd(self::GROUPS, $group);
        });
    }

    /** Moves finished groups into the database. Safe to run twice. */
    public function collect(): void
    {
        $current = intdiv(now()->getTimestamp(), self::SECONDS) * self::SECONDS;

        foreach (Redis::smembers(self::GROUPS) as $group) {
            if ((int) $group >= $current) {
                continue;
            }

            $values = Redis::hgetall("metrics:requests:{$group}");

            if ($values !== []) {
                $histogram = [];

                foreach ([...self::LIMITS, 0] as $limit) {
                    $histogram[(string) $limit] = (int) ($values["to:{$limit}"] ?? 0);
                }

                DB::table('request_metrics')->upsert([[
                    'bucket' => CarbonImmutable::createFromTimestampUTC((int) $group),
                    'requests' => (int) ($values['requests'] ?? 0),
                    'errors' => (int) ($values['errors'] ?? 0),
                    'histogram' => json_encode($histogram),
                ]], ['bucket'], ['requests', 'errors', 'histogram']);
            }

            Redis::srem(self::GROUPS, $group);
        }

        DB::table('request_metrics')->where('bucket', '<', now()->subDays(90))->delete();
    }

    /** @return list<array{at: string, requests: int, errors: int, p95: int|null}> 24 hours, oldest first */
    public function lastDay(): array
    {
        $rows = DB::table('request_metrics')
            ->where('bucket', '>=', now()->subHours(23)->startOfHour())
            ->orderBy('bucket')
            ->get()
            ->groupBy(fn ($row): string => CarbonImmutable::parse($row->bucket)->utc()->format('Y-m-d H'));

        $hours = [];

        for ($ago = 23; $ago >= 0; $ago--) {
            $hour = CarbonImmutable::now('UTC')->subHours($ago)->startOfHour();
            $group = $rows->get($hour->format('Y-m-d H'), collect());

            $hours[] = [
                'at' => $hour->toIso8601String(),
                'requests' => (int) $group->sum('requests'),
                'errors' => (int) $group->sum('errors'),
                'p95' => $this->percentile(array_values($group->map($this->histogram(...))->all())),
            ];
        }

        return $hours;
    }

    /**
     * The time that 95 of 100 requests stay under.
     *
     * @param  list<array<string, int>>  $histograms
     */
    public function percentile(array $histograms, float $share = 0.95): ?int
    {
        $counts = array_fill_keys(array_map(strval(...), [...self::LIMITS, 0]), 0);

        foreach ($histograms as $histogram) {
            foreach ($histogram as $limit => $count) {
                $counts[$limit] += $count;
            }
        }

        $total = array_sum($counts);

        if ($total === 0) {
            return null;
        }

        $seen = 0;

        foreach (self::LIMITS as $limit) {
            $seen += $counts[(string) $limit];

            if ($seen >= $total * $share) {
                return $limit;
            }
        }

        return 10000;
    }

    /** @return array<string, int> */
    private function histogram(object $row): array
    {
        return array_map(intval(...), json_decode($row->histogram ?? '{}', true));
    }

    private function limitFor(int $ms): int
    {
        foreach (self::LIMITS as $limit) {
            if ($ms <= $limit) {
                return $limit;
            }
        }

        return 0; // slower than the last limit
    }
}
