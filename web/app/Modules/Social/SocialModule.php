<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Modules\Social\Contracts\SocialPosts;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class SocialModule extends Module
{
    public function key(): string
    {
        return 'social';
    }

    public function name(): string
    {
        return 'Social accounts';
    }

    public function description(): string
    {
        return 'Connect a Facebook Page, Instagram or LinkedIn once, then post from here with one press. Open it after Meta approved the app.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('social.day', 'Posts for one member in a day', 'All their accounts together. The places have limits of their own.', 'integer', 15, ['min:1', 'max:100'], normal: [5, 40])];
    }

    public function menuFor(RoleContext $role): array
    {
        $user = auth()->user();

        return $role->role !== Role::Admin && $user !== null && app(Poster::class)->isOpen($user) ? [new MenuItem('Social accounts', '/social', 'social', 14)] : [];
    }

    public function bindings(): array
    {
        return [SocialPosts::class => Poster::class];
    }

    public function commands(): array
    {
        return [Forget::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('social:forget')->dailyAt('03:45')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function listeners(): array
    {
        return ['account.erased' => [OnAccountErased::class]];
    }
}
