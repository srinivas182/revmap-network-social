<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\Writer;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use Illuminate\Console\Scheduling\Schedule;

final class AssistantModule extends Module
{
    public function key(): string
    {
        return 'assistant';
    }

    public function name(): string
    {
        return 'AI assistant';
    }

    public function description(): string
    {
        return 'Drafts and improves words for people to check, and counts credits. Ask SRE arrives in sprint 13.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('assistant.tools', 'AI tools for agents and agencies', 'Draft with AI, Improve with AI and the credits page. Needs the Anthropic key in Integrations.')];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('assistant.model', 'AI model', 'The exact model name from the Claude Console.', 'text', 'claude-sonnet-5-6'),
            new SettingDefinition('assistant.free-agency', 'Free credits each month for an agency', 'Shared by everyone in the agency.', 'integer', 100, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.free-person', 'Free credits each month for an agent alone', 'For agents who are not in an agency.', 'integer', 30, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.free-daily', 'AI searches a day that SRE pays for', 'After this many, search still works, without AI.', 'integer', 2000, ['min:0', 'max:10000000']),
            ...array_map(fn (Task $task): SettingDefinition => new SettingDefinition($task->setting(), "{$task->label()}: credits", 'How many credits one use takes.', 'integer', $task->usualCost(), ['min:0', 'max:1000']), Task::paid()),
        ];
    }

    public function menuFor(RoleContext $role): array
    {
        return match (true) {
            $role->role === Role::Admin => [new MenuItem('AI and credits', '/admin/ai', 'ai', 22, StaffArea::Assistant)],
            in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser], true) && app(Features::class)->enabled('assistant.tools', auth()->user()) => [new MenuItem('AI credits', '/ai-credits', 'ai', 60)],
            default => [],
        };
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class]];
    }

    public function commands(): array
    {
        return [ReturnLost::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('assistant:return-lost')->everyTenMinutes()->onOneServer();
    }

    public function bindings(): array
    {
        return [Writer::class => ClaudeWriter::class, AiDesk::class => Credits::class];
    }

    public function overview(): string
    {
        return AssistantOverview::class;
    }
}
