<?php

declare(strict_types=1);

namespace App\Modules\Health;

final class HealthReport
{
    public function __construct(private readonly RequestMetrics $metrics) {}

    /** @return float|null share of checks that were not "down", or null before the first check */
    public function uptime(int $days): ?float
    {
        $row = HealthSample::query()->toBase()
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw("count(*) as total, count(*) filter (where status = 'down') as down")
            ->first();

        return $row === null || (int) $row->total === 0
            ? null
            : round((1 - $row->down / $row->total) * 100, 2);
    }

    /** @return list<array{at: string, status: string|null}> worst state of each day, oldest first */
    public function days(int $days): array
    {
        $rows = HealthSample::query()->toBase()
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->selectRaw("(created_at at time zone 'UTC')::date as day, bool_or(status = 'down') as down, bool_or(status = 'warn') as warn")
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $result = [];

        for ($ago = $days - 1; $ago >= 0; $ago--) {
            $day = now()->subDays($ago)->toDateString();
            $row = $rows->get($day);
            $result[] = ['at' => $day, 'status' => $row === null ? null : ($row->down ? 'down' : ($row->warn ? 'warn' : 'ok'))];
        }

        return $result;
    }

    /** @return array{hours: list<array{at: string, requests: int, errors: int, p95: int|null}>, requests: int, errors: int, errorRate: float|null} */
    public function traffic(): array
    {
        $hours = $this->metrics->lastDay();
        $requests = array_sum(array_column($hours, 'requests'));
        $errors = array_sum(array_column($hours, 'errors'));

        return [
            'hours' => $hours,
            'requests' => $requests,
            'errors' => $errors,
            'errorRate' => $requests === 0 ? null : round($errors / $requests * 100, 2),
        ];
    }
}
