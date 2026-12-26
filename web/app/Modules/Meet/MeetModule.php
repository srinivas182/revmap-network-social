<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use App\Modules\Meet\Contracts\VideoRooms;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;

final class MeetModule extends Module
{
    public function key(): string
    {
        return 'meet';
    }

    public function name(): string
    {
        return 'Video calls';
    }

    public function description(): string
    {
        return 'Booked calls and private visits by video. With the own room of the agent, or a new room each time from Google Meet or Zoom in Integrations.';
    }

    public function menuFor(RoleContext $role): array
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent], true) ? [new MenuItem('Video calls', '/video', 'video', 15)] : [];
    }

    public function bindings(): array
    {
        return [VideoRooms::class => Rooms::class];
    }

    public function commands(): array
    {
        return [ForgetRooms::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('meet:forget')->dailyAt('03:40')->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function samples(): string
    {
        return MeetSamples::class;
    }
}
