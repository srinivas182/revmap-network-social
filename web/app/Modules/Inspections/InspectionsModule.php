<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Inspections\Contracts\Calendars;
use App\Modules\Inspections\Contracts\Met;
use App\Modules\Inspections\Contracts\Viewing;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class InspectionsModule extends Module
{
    public function key(): string
    {
        return 'inspections';
    }

    public function name(): string
    {
        return 'Inspections';
    }

    public function description(): string
    {
        return 'Booking a visit, checking in at the door, calendars, and the thank-you after.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('inspections.on', 'Booking and running visits', 'Buyers book open homes and ask for private visits. Agents check people in with a code on their screen. Needs email.'),
            new Feature('inspections.weekly', 'News about a visited home, each week', 'Someone who came to see a home hears once a week what is new: the price and the next open home. It stops with one press, or when the home is sold or taken off.'),
            new Feature('inspections.texts', 'Visit reminders by text', 'A text two hours before. Each text costs SRE money. Needs Twilio.'),
        ];
    }

    public function settings(): array
    {
        return [new SettingDefinition('inspections.sign-in', 'Inspection times only after signing in', 'On: the page of a home says that an inspection is planned. Someone signs in and presses it, and then sees the times. Off: everyone reads the times, and books without an account.', 'boolean', true), new SettingDefinition('inspections.keep-months', 'Keep personal details of visitors for this many months', 'After that, only the numbers stay.', 'integer', 24, ['min:3', 'max:84'])];
    }

    public function skills(): string
    {
        return VisitSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        if (! app(Features::class)->enabled('inspections.on', auth()->user())) {
            return [];
        }

        return match (true) {
            $role->role === Role::Buyer => [new MenuItem('My visits', '/my-visits', 'visits', 13)],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) => [new MenuItem('Inspections', '/inspections', 'visits', 13, permission: Permission::Inspections)],
            default => [],
        };
    }

    public function bindings(): array
    {
        return [Viewing::class => Offers::class, Calendars::class => Calendar::class, Met::class => MetThere::class];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class], 'listing.changed' => [OnListingChanged::class], 'lead.inspection' => [OnInspectionChosen::class]];
    }

    public function commands(): array
    {
        return [Rounds::class, Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('inspections:rounds')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('inspections:forget')->dailyAt('03:20')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function today(): string
    {
        return InspectionsToday::class;
    }

    public function samples(): string
    {
        return InspectionsSamples::class;
    }

    public function moments(): string
    {
        return VisitMoments::class;
    }
}
