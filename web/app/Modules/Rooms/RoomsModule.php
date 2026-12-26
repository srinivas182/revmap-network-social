<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Modules\Groups\Contracts\GroupAccounts;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Inertia;

final class RoomsModule extends Module
{
    public function key(): string
    {
        return 'rooms';
    }

    public function name(): string
    {
        return 'Group rooms';
    }

    public function description(): string
    {
        return 'One chat room for each community group. Its managers open it and look after it. Needs Messages and Community groups.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('rooms.keep-months', 'Keep messages of group rooms for this many months', 'Then they are removed. A pinned message stays.', 'integer', 12, ['min:1', 'max:60'])];
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [new MenuItem('Group rooms', '/admin/rooms', 'rooms', 17, StaffArea::Support)];
        }

        $user = auth()->user();

        return $user !== null && app(GroupAccounts::class)->of($user) !== [] ? [new MenuItem('Group chat', '/rooms', 'rooms', 13)] : [];
    }

    public function boot(): void
    {
        Inertia::share('roomNews', fn (): int => ($user = auth()->user()) !== null && app(Features::class)->enabled($this->switchKey(), $user) ? app(Rooms::class)->unread($user) : 0);
    }

    public function commands(): array
    {
        return [Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('rooms:forget')->dailyAt('03:35')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return RoomsWork::class;
    }

    public function samples(): string
    {
        return RoomsSamples::class;
    }
}
