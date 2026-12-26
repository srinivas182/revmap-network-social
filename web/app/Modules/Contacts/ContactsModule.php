<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Console\Scheduling\Schedule;

final class ContactsModule extends Module
{
    public function key(): string
    {
        return 'contacts';
    }

    public function name(): string
    {
        return 'Contacts';
    }

    public function description(): string
    {
        return 'An address book for every role: people from a file, from leads or typed in, with notes, private or shared with the agency.';
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [] : [new MenuItem('Contacts', '/contacts', 'contacts', 13)];
    }

    public function commands(): array
    {
        return [Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('contacts:forget')->dailyAt('03:50')->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function skills(): string
    {
        return ContactSkills::class;
    }

    public function samples(): string
    {
        return ContactsSamples::class;
    }
}
