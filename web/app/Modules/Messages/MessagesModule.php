<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Modules\Module;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Support\Facades\Mail;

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
        return [Messenger::class => Messages::class];
    }

    public function overview(): string
    {
        return MessagesOverview::class;
    }

    public function boot(): void
    {
        Mail::extend('platform', fn (): PlatformTransport => app(PlatformTransport::class));
    }
}
