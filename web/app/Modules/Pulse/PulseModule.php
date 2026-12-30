<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Modules\Pulse\Contracts\HomeSteps;
use App\Modules\Pulse\Contracts\HomeTotals;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class PulseModule extends Module
{
    public function key(): string
    {
        return 'pulse';
    }

    public function name(): string
    {
        return 'Property pulse';
    }

    public function bindings(): array
    {
        return [HomeSteps::class => Steps::class, HomeTotals::class => Totals::class];
    }

    public function description(): string
    {
        return 'What people do on the page of each home, and which members seem most serious. Agents see a code and never a name.';
    }

    public function menuFor(RoleContext $role): array
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) ? [new MenuItem('Property pulse', '/pulse', 'pulse', 12)] : [];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => app(Beat::class)->forget())->name('pulse:forget')->dailyAt('03:40')->onOneServer();
    }

    public function boot(): void
    {
        Inertia::share('pulse', fn (): bool => app(Features::class)->enabled('module.pulse', auth()->user()));
    }

    public function samples(): string
    {
        return PulseSamples::class;
    }
}
