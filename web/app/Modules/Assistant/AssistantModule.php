<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Contracts\Writer;
use App\Platform\Modules\Module;
use App\Platform\Settings\SettingDefinition;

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
        return 'Drafts words for people to check. Ask SRE arrives in sprint 13.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function settings(): array
    {
        return [new SettingDefinition('assistant.model', 'AI model', 'The exact model name from the Claude Console.', 'text', 'claude-sonnet-5-6')];
    }

    public function bindings(): array
    {
        return [Writer::class => ClaudeWriter::class];
    }
}
