<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use App\Modules\Ideas\Contracts\FaultDesk;
use App\Platform\Settings\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class KeepFault implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @param  list<string>  $trace */
    public function __construct(public readonly string $print, public readonly string $place, public readonly string $title, public readonly ?string $page, public readonly array $trace, public readonly string $version, public readonly int $times, public readonly ?string $who)
    {
        $this->onQueue('events');
    }

    public function handle(FaultDesk $desk, Settings $settings): void
    {
        $isNewPerson = $this->who !== null && Cache::add("watchover:who:{$this->print}:{$this->who}", 1, 86400);
        DB::table('faults')->insertOrIgnore(['print' => $this->print, 'place' => $this->place, 'title' => $this->title, 'page' => $this->page, 'trace' => json_encode($this->trace, JSON_THROW_ON_ERROR), 'version' => $this->version, 'first_at' => now(), 'last_at' => now()]);
        $fault = Fault::query()->where('print', $this->print)->firstOrFail();
        DB::update('update faults set times = times + ?, people = people + ?, last_at = ?, version = ?, trace = ?::jsonb where id = ?', [$this->times, $isNewPerson ? 1 : 0, now(), $this->version, json_encode($this->trace, JSON_THROW_ON_ERROR), $fault->id]);
        DB::statement('insert into fault_hours (fault_id, hour, times) values (?, ?, ?) on conflict (fault_id, hour) do update set times = fault_hours.times + excluded.times', [$fault->id, now()->startOfHour(), $this->times]);
        $fault->refresh();

        if ($fault->idea_id !== null) {
            $desk->again($fault->idea_id, 'Our monitor saw it again, on '.now('Australia/Melbourne')->format('j F').'.');

            return;
        }

        if ($this->isEnough($fault, $settings) && $this->hasRoom($settings)) {
            $id = $desk->open($fault->title, Fault::PLACES[$fault->place].'. '.implode("\n", $fault->trace), $fault->page, $fault->place === 'slow' ? 'low' : ($fault->place === 'server' || $fault->place === 'job' ? 'medium' : 'low'));
            $id === null || $fault->update(['idea_id' => $id]);
        }
    }

    /** One fault on our server is enough. A browser can have its own reasons, and anyone can send us one, so there it takes more people. */
    private function isEnough(Fault $fault, Settings $settings): bool
    {
        return match ($fault->place) {
            'browser', 'app' => $fault->people >= (int) $settings->get('watchover.people'),
            'slow' => (int) DB::table('fault_hours')->where('fault_id', $fault->id)->where('hour', '>=', now()->subHours(1)->startOfHour())->sum('times') >= (int) $settings->get('watchover.slow-times'),
            default => true,
        };
    }

    private function hasRoom(Settings $settings): bool
    {
        return Fault::query()->whereNotNull('idea_id')->where('first_at', '>=', now()->subDay())->count() < (int) $settings->get('watchover.day-most');
    }
}
