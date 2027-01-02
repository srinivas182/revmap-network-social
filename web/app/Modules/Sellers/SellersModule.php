<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Listings\Contracts\OwnerGate;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Modules\Sellers\Contracts\SellerPays;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class SellersModule extends Module
{
    public function key(): string
    {
        return 'sellers';
    }

    public function name(): string
    {
        return 'Seller portal';
    }

    public function description(): string
    {
        return 'Private Property Cards, proof of ownership, comparing agents, and a live view with a weekly report for each seller.';
    }

    public function features(): array
    {
        return [
            new Feature('sellers.alone', 'Selling without an agent', 'Only in states that are open under Sellers, after a lawyer has read their steps.'),
            new Feature('sellers.report', 'Weekly report to sellers', 'An email each Monday at 9, for each home on the market.'),
        ];
    }

    public function settings(): array
    {
        return [new SettingDefinition('sellers.hours', 'Hours to look at the papers of an owner', 'Then it is late in the list of SRE.', 'integer', 24, ['min:1', 'max:120'])];
    }

    public function menuFor(RoleContext $role): array
    {
        $runs = $role->role === Role::Seller && Card::query()->where(['user_id' => auth()->id(), 'way' => 'alone'])->whereNotNull('listing_id')->exists();
        $on = fn (string $switch): bool => app(Features::class)->enabled($switch, auth()->user());

        return match (true) {
            $role->role === Role::Admin => [new MenuItem('Sellers', '/admin/sellers', 'sellers', 16, StaffArea::Listings)],
            $role->role === Role::Seller => [new MenuItem('Sell my home', '/sell', 'sellers', 11), ...($runs ? [new MenuItem('My listings', '/listings', 'listings', 11)] : []), ...($runs && $on('leads.on') ? [new MenuItem('Enquiries', '/enquiries', 'enquiries', 12)] : []), ...($runs && $on('inspections.on') ? [new MenuItem('Visits', '/inspections', 'visits', 13)] : [])],
            in_array($role->role, [Role::Agent, Role::Agency], true) => [new MenuItem('Sellers', '/sellers', 'sellers', 16, permission: Permission::Listings)],
            default => [],
        };
    }

    public function bindings(): array
    {
        return [HomeOwners::class => Owners::class, OwnerCards::class => HomeCards::class, OwnerGate::class => Gate::class, SellerPays::class => PayAsk::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'listing.changed' => [OnListingChanged::class]];
    }

    public function commands(): array
    {
        return [SendReports::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('sellers:reports')->weeklyOn(1, '9:00')->timezone('Australia/Melbourne')->withoutOverlapping(120)->onOneServer();
        $schedule->call(fn () => app(Papers::class)->dropOld())->name('sellers:drop-papers')->dailyAt('03:20')->onOneServer();
    }

    public function boot(): void
    {
        Inertia::share('sellers', fn (): bool => app(Features::class)->enabled('module.sellers', auth()->user()));
    }

    public function today(): string
    {
        return SellersToday::class;
    }

    public function work(): string
    {
        return SellersWork::class;
    }

    public function answers(): string
    {
        return SellerAnswers::class;
    }

    public function help(): string
    {
        return SellersHelp::class;
    }

    public function samples(): string
    {
        return SellersSamples::class;
    }
}
