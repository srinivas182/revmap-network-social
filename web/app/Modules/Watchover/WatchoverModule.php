<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use App\Modules\Watchover\Contracts\FaultLog;
use App\Platform\Features\Features;
use App\Platform\Modules\Module;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Support\Scrub;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;
use Laravel\Nightwatch\Facades\Nightwatch;
use Laravel\Nightwatch\Records;

final class WatchoverModule extends Module
{
    public function key(): string
    {
        return 'watchover';
    }

    public function name(): string
    {
        return 'Watchover';
    }

    public function description(): string
    {
        return 'Finds errors, slow pages and failed work by itself, and puts them in the list of ideas and issues. That list must be on too, at least for the SRE team.';
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('watchover.slow-ms', 'A page is too slow above (milliseconds)', 'Measured on our server.', 'integer', 3000, ['min:500', 'max:60000'], normal: [1000, 10000]),
            new SettingDefinition('watchover.slow-times', 'Slow times in two hours before it is on the list', 'One slow page can be chance.', 'integer', 5, ['min:1', 'max:1000'], normal: [3, 50]),
            new SettingDefinition('watchover.people', 'People with the same fault in a browser or the app', 'Fewer can be their own browser.', 'integer', 3, ['min:1', 'max:100'], normal: [2, 10]),
            new SettingDefinition('watchover.day-most', 'Most new faults on the list in a day', 'So a bad day stays readable.', 'integer', 50, ['min:1', 'max:1000'], normal: [20, 200]),
            new SettingDefinition('watchover.keep-days', 'Days that notes about faults are kept', 'They hold no personal details.', 'integer', 30, ['min:7', 'max:365'], normal: [14, 90]),
        ];
    }

    public function commands(): array
    {
        return [Tidy::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('watchover:tidy')->dailyAt('04:20')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function bindings(): array
    {
        return [FaultLog::class => Log::class];
    }

    public function boot(): void
    {
        app()->scoped(Catcher::class);
        Event::listen(JobFailed::class, fn (JobFailed $event) => $event->job->resolveName() === KeepFault::class ? null : app(Catcher::class)->thrown($event->exception, class_basename($event->job->resolveName())));
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            $start = $event->request->server('REQUEST_TIME_FLOAT');
            is_numeric($start) && app(Catcher::class)->served($event->request, (int) round((microtime(true) - (float) $start) * 1000));
        });
        Inertia::share('watch', fn (): bool => app(Features::class)->enabled('module.watchover', auth()->user()));
        $this->outside();
    }

    /** Laravel Nightwatch, when its key is set. It gets numbers and code, never who or which address. */
    private function outside(): void
    {
        Nightwatch::user(fn (Authenticatable $user): array => ['id' => $user->getAuthIdentifier()]);
        Nightwatch::redactRequests(function (Records\Request $one): void {
            $one->url = Scrub::clean((string) strtok($one->url, '?'));
            $one->ip = '0.0.0.0';
        });
        Nightwatch::redactOutgoingRequests(function (Records\OutgoingRequest $one): void {
            $one->url = Scrub::clean((string) strtok($one->url, '?'));
        });
        Nightwatch::redactExceptions(function (Records\Exception $one): void {
            $one->message = Scrub::clean($one->message);
        });
    }
}
