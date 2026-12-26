<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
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
        return 'The people of an agency or agent: from the file of their CRM, from leads or typed in, with tags, dates and notes. Campaigns write to them.';
    }

    public function menuFor(RoleContext $role): array
    {
        return Book::mayUse($role) ? [new MenuItem('Contacts', '/contacts', 'contacts', 12)] : [];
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

    public function moments(): string
    {
        return ContactMoments::class;
    }
}
