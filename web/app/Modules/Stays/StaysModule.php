<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Ledger\Contracts\Explains;
use App\Modules\Stays\Contracts\StayCounts;
use App\Modules\Stays\Contracts\StayPages;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class StaysModule extends Module
{
    public function key(): string
    {
        return 'stays';
    }

    public function name(): string
    {
        return 'Stays';
    }

    public function description(): string
    {
        return 'Homes for a holiday. SRE advertises them for a fixed price a week. Guests book here, and pay the owner.';
    }

    public function features(): array
    {
        return [
            new Feature('stays.fee', 'Fee for stays', 'Owners pay a fixed price a week for each home. While this is off, stays are free and nobody is asked.'),
            new Feature('stays.pay-path', 'Guests pay on the owner’s own Stripe page', 'The guest pays the owner and comes back by itself. SRE takes no part and never holds the money.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('stays.week-one', 'Price a week for one home, in dollars', 'With GST. A new price counts from the next payment of each owner. It is easier to set under Revenue settings, Stays prices.', 'integer', 30, ['min:1', 'max:1000'], normal: [10, 100]),
            new SettingDefinition('stays.week-two', 'Price a week for each home when an owner has 2 to 5', 'With GST, in dollars.', 'integer', 27, ['min:1', 'max:1000'], normal: [10, 100]),
            new SettingDefinition('stays.week-six', 'Price a week for each home when an owner has 6 or more', 'With GST, in dollars.', 'integer', 22, ['min:1', 'max:1000'], normal: [5, 100]),
            new SettingDefinition('stays.feature-week', 'Price a week for a featured home, in dollars', 'With GST, and with the normal price in it. It has a larger card and stands on top.', 'integer', 50, ['min:2', 'max:2000'], normal: [20, 200]),
            new SettingDefinition('stays.pay-weeks', 'Weeks in one payment', 'With 4, the card is charged every 4 weeks. A featured place and a boost last as long.', 'integer', 4, ['min:1', 'max:8'], normal: [1, 4]),
            new SettingDefinition('stays.free-weeks', 'Free weeks for a new home', 'One address has them once.', 'integer', 4, ['min:0', 'max:26'], normal: [1, 13]),
            new SettingDefinition('stays.year-months', 'A whole year at once costs as much as this many months', 'With 10, two months are free.', 'integer', 10, ['min:6', 'max:12'], normal: [9, 12]),
            new SettingDefinition('stays.hide-days', 'Days until a home that is not paid is hidden', 'The owner hears it on the day, and again before. It is back at once when it is paid.', 'integer', 2, ['min:1', 'max:60'], normal: [1, 14]),
            new SettingDefinition('stays.share-levels', 'Part of the fee for who introduced the owner, in percent', 'One number for one level, such as 30. More levels with a comma, such as 30,5,3. It is a part of our fee without GST, never of a booking.', 'text', '30', ['max:40', 'regex:/^\d{1,2}(\.\d{1,2})?(,\s?\d{1,2}(\.\d{1,2})?){0,5}$/']),
            new SettingDefinition('stays.wait-days', 'Days before such a part is ready', 'Counted from the payment, in case money goes back.', 'integer', 14, ['min:0', 'max:120'], normal: [7, 60]),
            new SettingDefinition('stays.number-states', 'States where a stay needs a registration number', 'With a comma between them, such as NSW,WA. Without the number a home there cannot go live.', 'text', 'NSW,WA', ['max:40', 'regex:/^[A-Z]{2,3}(,\s?[A-Z]{2,3})*$/']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return match ($role->role) {
            Role::Host => [new MenuItem('My stays', '/host', 'stays', 10), new MenuItem('Guests', '/host/guests', 'people', 10), new MenuItem('Questions', '/host/questions', 'messages', 10), new MenuItem('Calendar', '/host/calendar', 'visits', 11), new MenuItem('Numbers', '/host/numbers', 'reports', 13), ...(app(Features::class)->enabled('stays.fee', auth()->user()) ? [new MenuItem('Fees and boost', '/host/fees', 'boosts', 12)] : [])],
            Role::Guest => [new MenuItem('My trips', '/trips', 'stays', 10)],
            Role::Admin => [new MenuItem('Stays', '/admin/stays', 'stays', 17, StaffArea::Listings), new MenuItem('Stays prices', '/admin/stays/prices', 'rewards', 32, StaffArea::Money)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'billing.paid' => [OnPaid::class], 'billing.dropped' => [OnDropped::class], 'billing.received' => [OnReceipt::class], 'billing.changed' => [OnReceipt::class]];
    }

    public function bindings(): array
    {
        return [StayPages::class => Pages::class, StayCounts::class => Counts::class];
    }

    public function commands(): array
    {
        return [ReadCalendarsCommand::class, LookAtFeesCommand::class, LookAtTripsCommand::class, SendNumbersCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('stays:calendars')->everyFifteenMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('stays:trips')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('stays:numbers')->monthlyOn(2, '09:40')->timezone('Australia/Sydney')->onOneServer();
        $schedule->command('stays:fees')->dailyAt('08:20')->timezone('Australia/Sydney')->onOneServer();
    }

    public function answers(): string
    {
        return StayAnswers::class;
    }

    public function finds(): string
    {
        return StaysFinds::class;
    }

    public function work(): string
    {
        return StaysWork::class;
    }

    public function samples(): string
    {
        return StaysSamples::class;
    }

    public function boot(): void
    {
        app()->tag(StayReasons::class, Explains::class);
    }
}
