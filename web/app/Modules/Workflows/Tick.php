<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Every minute: what waited goes on, and what goes by the clock starts. */
final class Tick extends Command
{
    protected $signature = 'workflows:tick';

    protected $description = 'Goes on with workflows that waited, and starts those that go by the clock';

    public function handle(Start $start): int
    {
        Run::query()->where('status', 'waiting')->where('due_at', '<=', now())->orderBy('due_at')->limit(2000)->pluck('id')->each(fn (int $id) => DoRun::dispatch($id));
        // A run that lost its job in a restart.
        Run::query()->where('status', 'ready')->whereBetween('created_at', [now()->subDay(), now()->subMinutes(15)])->limit(500)->pluck('id')->each(fn (int $id) => DoRun::dispatch($id));
        $now = CarbonImmutable::now('Australia/Melbourne');

        foreach (Workflow::query()->with('user')->where('is_on', true)->whereIn('trigger', ['time.week', 'time.month'])->lazyById(200) as $flow) {
            $clock = $flow->clock ?? ['at' => '09:00'];
            $isToday = $flow->trigger === 'time.month' ? $now->day === ($clock['day'] ?? 1) : in_array($now->dayOfWeekIso, $clock['days'] ?? [], true);
            $at = $now->setTimeFromTimeString($clock['at']);

            // Switched on after its time today: it starts next time. A server that slept for an hour catches up.
            if ($isToday && $at->lte($now) && $at->gt($now->subHour()) && ($flow->turned_on_at === null || $flow->turned_on_at->lte($at))) {
                $start->run($flow, 'time.'.$at->format('Y-m-d.H:i'), ['title' => $flow->name, 'link' => '/tasks'], $flow->user_id);
            }
        }

        // What it did is kept for three months.
        $now->format('H:i') === '03:10' && Run::query()->whereNotNull('finished_at')->where('created_at', '<', now()->subDays(90))->delete();

        return self::SUCCESS;
    }
}
