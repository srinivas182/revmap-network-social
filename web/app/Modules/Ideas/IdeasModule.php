<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Inertia\Inertia;

final class IdeasModule extends Module
{
    public function key(): string
    {
        return 'ideas';
    }

    public function name(): string
    {
        return 'Ideas and issues';
    }

    public function description(): string
    {
        return 'Every member can send an idea or say what is wrong, see each step, and is thanked when it is live.';
    }

    public function features(): array
    {
        return [new Feature('ideas.wall', 'Recognition wall', 'A public page with the names of people whose ideas went live, only after they say yes. It never shows what the idea was.')];
    }

    public function settings(): array
    {
        return [
            ...array_map(fn (string $size, int $credits): SettingDefinition => new SettingDefinition("ideas.credits-{$size}", "AI credits for a {$size} idea", 'The first person who told us gets them when it is live.', 'integer', $credits, ['min:0', 'max:10000']), array_keys(Desk::SIZES), Desk::SIZES),
            new SettingDefinition('ideas.signed-by', 'Who signs the thank-you email', 'The name of a person who agreed to it. Empty: the team at Social Real Estate.', 'text', '', ['nullable', 'max:80']),
            new SettingDefinition('ideas.signed-as', 'Their role, under the name', 'Such as: Founder, Social Real Estate.', 'text', '', ['nullable', 'max:80']),
            new SettingDefinition('ideas.hours', 'Hours to look at a new idea', 'Then it is late in the list of SRE. A security report always has 4 hours.', 'integer', 72, ['min:1', 'max:720']),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? [new MenuItem('Ideas', '/admin/ideas', 'ideas', 21, StaffArea::Ideas), new MenuItem('Send an idea', '/ideas', 'idea', 97)] : [new MenuItem('Ideas', '/ideas', 'idea', 62)];
    }

    public function listeners(): array
    {
        return ['idea.came' => [FindSame::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function work(): string
    {
        return IdeasWork::class;
    }

    public function answers(): string
    {
        return IdeaAnswers::class;
    }

    public function boot(): void
    {
        Inertia::share('wall', fn (): bool => app(Features::class)->enabled('module.ideas', auth()->user()) && app(Features::class)->enabled('ideas.wall', auth()->user()));
        // The pop-up in the back office.
        Inertia::share('thanked', function (): ?array {
            $user = auth()->user();

            return $user instanceof User && app(Features::class)->enabled('module.ideas', $user) ? IdeasController::unseen($user) : null;
        });
    }
}
