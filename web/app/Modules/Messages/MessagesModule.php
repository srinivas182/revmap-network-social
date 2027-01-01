<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\NewsReaders;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\Contracts\OwnLetters;
use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;

final class MessagesModule extends Module
{
    public function key(): string
    {
        return 'messages';
    }

    public function name(): string
    {
        return 'Emails and texts';
    }

    public function description(): string
    {
        return 'Sends every email and text in the Social Real Estate design.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('messages.news', 'News by email', 'SRE may send its own emails to the members who said yes to news. Each one ends with a link that stops them.'), new Feature('messages.push', 'Alerts on the phone', 'The app may show alerts. Costs nothing for each alert.'), new Feature('messages.texts', 'Alerts by text', 'People may choose texts for messages, leads and visits. Each text costs SRE money. Needs Twilio.')];
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [ReleaseAlerts::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('alerts:release')->everyMinute()->withoutOverlapping(5)->onOneServer();
    }

    public function menu(): array
    {
        return [new MenuItem('Emails', '/admin/emails', 'mail', 27, StaffArea::Pages)];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('messages.company', 'Sender name', 'People see this name in their inbox.', 'text', 'Social Real Estate'),
            new SettingDefinition('messages.sender-email', 'Sender email', 'Must be a sender that Brevo has verified.', 'email', 'hello@socialrealestate.ai'),
            new SettingDefinition('messages.support-email', 'Support email', 'Shown at the end of every email.', 'email', null),
            new SettingDefinition('messages.address', 'Company details', 'Company name, ABN and address, shown at the end of every email.', 'text', 'Social Real Estate Pty Ltd'),
        ];
    }

    public function bindings(): array
    {
        return [Messenger::class => Messages::class, Notifier::class => Alerts::class, OwnLetters::class => HqLetters::class, NewsReaders::class => Readers::class, Live::class => LiveLine::class];
    }

    public function samples(): string
    {
        return MessagesSamples::class;
    }

    public function overview(): string
    {
        return MessagesOverview::class;
    }

    public function boot(): void
    {
        Broadcast::channel('person.{id}', fn (User $user, int $id): bool => $user->id === $id);

        Inertia::share('myNews', function (): ?array {
            $user = auth()->user();

            return $user instanceof User ? ['me' => $user->id, 'line' => LiveLine::door(), ...app(Bell::class)->numbers($user)] : null;
        });
        Mail::extend('platform', fn (): PlatformTransport => app(PlatformTransport::class));
    }
}
