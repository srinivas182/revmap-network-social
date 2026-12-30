<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Modules\Offers\Contracts\HomeOffers;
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

final class OffersModule extends Module
{
    public function key(): string
    {
        return 'offers';
    }

    public function name(): string
    {
        return 'Make an offer';
    }

    public function description(): string
    {
        return 'Offers for a home with the same rules for every buyer, a countdown, a yes from the seller and a record that cannot be changed.';
    }

    public function features(): array
    {
        return [new Feature('offers.campaigns', 'Campaign details', 'For an agent: every home that was shared or took offers, with its days, its shares and its offers.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('offers.advice', 'Who approved the words and steps of offers', 'The lawyer and the date. Nobody can offer without it.', 'text', null, ['max:160'], isSensitive: true),
            new SettingDefinition('offers.late-minutes', 'A late offer gives everyone this many minutes', 'For homes where the agent chooses this rule.', 'integer', 10, ['min:2', 'max:60'], normal: [5, 20]),
            new SettingDefinition('offers.late-hours', 'Late offers move the end this many hours at most', 'After that it closes on time.', 'integer', 2, ['min:1', 'max:24'], normal: [1, 4]),
            new SettingDefinition('offers.may-lower', 'Buyers may lower their price', 'Off is safer: nobody can lift the highest price for a while and then go down.', 'boolean', false),
            new SettingDefinition('offers.may-return', 'Buyers may offer again after they took an offer back', 'Off is safer, for the same reason.', 'boolean', false),
            new SettingDefinition('offers.by-agency', 'Agencies can take offers', 'On: the owner and the office of an agency open offers and answer buyers, also when the agent is away. Off: only the agent of the property and the seller do. The agency still sees the offers.', 'boolean', true),
            new SettingDefinition('offers.code', 'A code before a buyer is chosen', 'On: the agent types a code from their own mobile, so nobody chooses a buyer by mistake or on an open computer. It needs the text service. Off: one press and one yes.', 'boolean', false),
            new SettingDefinition('offers.agent-decides', 'The agent selects the winner', 'On: the agent selects the winner and says that the seller agrees. Off: a seller who is on SRE must say yes themselves.', 'boolean', true),
            new SettingDefinition('offers.hold-doubts', 'SRE looks at a doubtful offer first', 'An offer from the same browser as the agent or the seller. On: nobody can choose it, and it does not count, until SRE has looked. Off: the agent sees a mark and decides.', 'boolean', false),
            new SettingDefinition('offers.id-days', 'Delete the ID of buyers after this many days', 'Counted from the day the round ended.', 'integer', 90, ['min:7', 'max:365'], isSensitive: true, normal: [30, 120]),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        $user = auth()->user();

        return match (true) {
            $role->role === Role::Admin => [new MenuItem('Offers', '/admin/offers', 'offers', 16, StaffArea::Listings)],
            ! app(OnPage::class)->isOpen($user) => [],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff], true) => [new MenuItem('Offers', '/offers', 'offers', 14, permission: Permission::Offers), ...(app(Features::class)->enabled('offers.campaigns', $user) ? [new MenuItem('Campaign details', '/offers/campaigns', 'results', 14, permission: Permission::Offers)] : [])],
            default => $role->role === Role::Seller || Offer::query()->where('user_id', $user?->id)->exists() ? [new MenuItem('Offers', '/offers', 'offers', 14)] : [],
        };
    }

    public function boot(): void
    {
        Inertia::share('offering', fn (): bool => app(OnPage::class)->isOpen(auth()->user()));
    }

    public function bindings(): array
    {
        return [HomeOffers::class => OnPage::class];
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'account.erased' => [OnAccountErased::class], 'listing.changed' => [OnListingChanged::class]];
    }

    public function opens(): array
    {
        return ['offers' => OfferDoor::class];
    }

    public function commands(): array
    {
        return [OffersClock::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('offers:clock')->everyMinute()->withoutOverlapping(5)->onOneServer();
        $schedule->call(fn () => app(Deal::class)->forget())->name('offers:forget')->dailyAt('03:50')->onOneServer();
    }

    public function today(): string
    {
        return OffersToday::class;
    }

    public function work(): string
    {
        return OffersWork::class;
    }

    public function answers(): string
    {
        return OfferAnswers::class;
    }

    public function samples(): string
    {
        return OffersSamples::class;
    }
}
