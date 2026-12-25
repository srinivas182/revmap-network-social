<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\SettingDefinition;
use Inertia\Inertia;

final class SharingModule extends Module
{
    public function key(): string
    {
        return 'sharing';
    }

    public function name(): string
    {
        return 'Share links';
    }

    public function description(): string
    {
        return 'Gives each member their own link to any page, and remembers who brought each visitor.';
    }

    public function features(): array
    {
        return [new Feature('sharing.earn', 'Share and earn page', 'Good homes to share, words and pictures for a post, and what it brought.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('sharing.ad', 'First line of a post, for a person', 'It must start with "Ad", so people see at once that someone may earn. Ask the lawyer.', 'text', 'Ad: I may earn a reward if you join or buy through this link.', ['required', 'regex:/^(Ad|Advertisement|Paid partnership)\b/', 'max:160'], isSensitive: true),
            new SettingDefinition('sharing.ad-group', 'First line of a post, for a group', 'Write {group} where the name goes.', 'text', 'Ad: {group} may raise money if you join or buy through this link.', ['required', 'regex:/^(Ad|Advertisement|Paid partnership)\b.*\{group\}/', 'max:160'], isSensitive: true),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [];
        }

        $earn = app(Features::class)->enabled('sharing.earn', auth()->user());

        return [...($earn ? [new MenuItem('Share and earn', '/share', 'earn', in_array($role->role, [Role::Socialiser, Role::Community], true) ? 11 : 13)] : []), new MenuItem('My shares', '/shares', 'shares', 13)];
    }

    public function boot(): void
    {
        Inertia::share('earn', fn (): bool => app(Features::class)->enabled('module.sharing', auth()->user()) && app(Features::class)->enabled('sharing.earn', auth()->user()));
        Inertia::share('ad', fn (): ?string => auth()->user() === null ? null : app(Links::class)->ad(auth()->user(), null));
    }

    public function listeners(): array
    {
        return ['lead.won' => [OnLeadWon::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function bindings(): array
    {
        return [ShareTrail::class => Trail::class];
    }

    public function help(): string
    {
        return SharingHelp::class;
    }
}
