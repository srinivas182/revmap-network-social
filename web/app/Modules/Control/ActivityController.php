<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Platform\Audit\AuditEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController
{
    public function __invoke(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));

        $entries = AuditEntry::query()
            ->with('user:id,name')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($inner) => $inner
                    ->whereLike('action', $like)
                    ->orWhereLike('subject', $like)
                    ->orWhereLike('reason', $like));
            })
            ->latest('id')
            ->cursorPaginate(25)
            ->withQueryString();

        return Inertia::render('control/activity', [
            'search' => $search, ...$this->numbers(),
            'entries' => array_map(fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'at' => $entry->created_at->toIso8601String(),
                'who' => $entry->user->name ?? 'System',
                'action' => $entry->action,
                'subject' => $entry->subject,
                'before' => $entry->before,
                'after' => $entry->after,
                'reason' => $entry->reason,
            ], $entries->items()),
            'older' => $entries->nextPageUrl(),
            'newer' => $entries->previousPageUrl(),
        ]);
    }

    /**
     * Counted once in five minutes: a busy day has many lines.
     *
     * @return array{days: list<array{at: string, total: int}>, parts: list<array{key: string, total: int}>, people: int, reasons: int|null}
     */
    private function numbers(): array
    {
        return Cache::remember('activity.numbers', 300, function (): array {
            $from = today()->subDays(27);
            $days = AuditEntry::query()->toBase()->where('created_at', '>=', $from)->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
            $week = fn () => AuditEntry::query()->toBase()->where('created_at', '>=', now()->subDays(7));
            $parts = $week()->selectRaw("split_part(action, '.', 1) as part, count(*) as total")->groupBy('part')->orderByDesc('total')->limit(8)->pluck('total', 'part');
            $ours = $week()->where(fn ($any) => $any->where('action', 'like', 'setting.%')->orWhere('action', 'like', 'switch.%'))->selectRaw("count(*) as total, count(*) filter (where coalesce(reason, '') <> '') as told")->firstOrFail();

            return [
                'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(27, 0)),
                'parts' => array_map(fn (string $key): array => ['key' => $key, 'total' => (int) $parts[$key]], array_map(strval(...), array_keys($parts->all()))),
                'people' => $week()->whereNotNull('user_id')->distinct()->count('user_id'),
                'reasons' => (int) $ours->total === 0 ? null : (int) round((int) $ours->told / (int) $ours->total * 100),
            ];
        });
    }
}
