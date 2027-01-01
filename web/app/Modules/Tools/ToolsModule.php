<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Modules\Tools\Contracts\BuyerTotals;
use App\Modules\Tools\Contracts\HomesElsewhere;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use Inertia\Inertia;

final class ToolsModule extends Module
{
    public function key(): string
    {
        return 'tools';
    }

    public function name(): string
    {
        return 'Calculators';
    }

    public function description(): string
    {
        return 'Stamp duty for each state, what a loan costs, and what selling costs. General information, with the source and the day.';
    }

    public function features(): array
    {
        return [new Feature('tools.checks', 'Look at a home', 'Buyers rate any home on their phone, on SRE or not, and see which one fits them. Private, unless they share a folder.')];
    }

    public function settings(): array
    {
        return [new SettingDefinition('tools.rate', 'Loan rate in the example, in percent', 'People type their own. This is only where the calculator starts.', 'text', '6.0', ['numeric', 'between:0.1,20'])];
    }

    public function menuFor(RoleContext $role): array
    {
        return match ($role->role) {
            Role::Admin => [new MenuItem('Stamp duty', '/admin/duty', 'duty', 44, StaffArea::Pages), new MenuItem('What buyers think', '/admin/assessments', 'compare', 45, StaffArea::Listings)],
            Role::Advertiser => [],
            default => [...app(Features::class)->enabled('tools.checks', auth()->user()) && in_array($role->role, [Role::Buyer, Role::BuyersAgent, Role::Seller, Role::Socialiser, Role::Community], true) ? [new MenuItem('Property assessment', '/my-homes', 'compare', 12)] : [], new MenuItem('Calculators', '/calculators', 'duty', 35)],
        };
    }

    public function boot(): void
    {
        Inertia::share('tools', fn (): array => ['sums' => app(Features::class)->enabled('module.tools', auth()->user()), 'rate' => (float) app(Settings::class)->get('tools.rate'), 'checks' => auth()->user() !== null && app(Features::class)->enabled('tools.checks', auth()->user())]);
    }

    public function bindings(): array
    {
        return [HomesElsewhere::class => Elsewhere::class, BuyerTotals::class => Totals::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'listing.changed' => [OnListingChanged::class]];
    }

    public function work(): string
    {
        return ToolsWork::class;
    }

    public function samples(): string
    {
        return ToolsSamples::class;
    }
}
