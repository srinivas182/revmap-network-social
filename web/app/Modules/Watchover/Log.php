<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use App\Modules\Watchover\Contracts\FaultLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class Log implements FaultLog
{
    public function of(int $ideaId): array
    {
        return $this->tell(Fault::query()->where('idea_id', $ideaId)->orderByDesc('last_at')->limit(5)->get());
    }

    public function near(string $page, CarbonImmutable $at): array
    {
        $hours = DB::table('fault_hours')->whereBetween('hour', [$at->subHours(2), $at->addHour()])->select('fault_id');

        return $this->tell(Fault::query()->where('page', $page)->whereIn('id', $hours)->orderByDesc('last_at')->limit(5)->get());
    }

    /**
     * @param  Collection<int, Fault>  $all
     * @return list<array{title: string, place: string, page: string|null, trace: list<string>, version: string, times: int, people: int, first: string, last: string, days: list<array{at: string, total: int}>}>
     */
    private function tell(Collection $all): array
    {
        $days = DB::table('fault_hours')->whereIn('fault_id', $all->modelKeys())->where('hour', '>=', now()->subDays(13)->startOfDay())->selectRaw('fault_id, hour::date as day, sum(times) as total')->groupBy('fault_id', 'day')->get()->groupBy('fault_id')->map(fn ($rows) => $rows->pluck('total', 'day'));

        return array_values($all->map(fn (Fault $one): array => [
            'title' => $one->title, 'place' => Fault::PLACES[$one->place] ?? $one->place, 'page' => $one->page, 'trace' => $one->trace, 'version' => $one->version, 'times' => $one->times, 'people' => $one->people, 'first' => $one->first_at->toIso8601String(), 'last' => $one->last_at->toIso8601String(),
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$one->id][$day] ?? 0)], range(13, 0)),
        ])->all());
    }
}
