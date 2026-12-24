<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AssistantOverview implements ProvidesOverview
{
    public function __construct(private readonly Credits $credits, private readonly Settings $settings) {}

    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $asked = Purse::query()->whereNotNull('asked_at')->count();

        $tasks = $asked === 0 ? [] : [new Task("{$asked} ".Str::plural('member', $asked).' asked for more AI credits', 'Add credits or call them.', 'Open', '/admin/ai', 'info', 5)];
        $unknown = DB::table('ai_answers')->where('state', 'unknown')->where('created_at', '>=', now()->subWeek())->count();
        $unknown > 0 && $tasks[] = new Task("{$unknown} ".Str::plural('question', $unknown).' without an answer this week', 'A help page can answer the next person.', 'See', '/admin/ai/answers', 'plain', 7);
        $limit = (int) $this->settings->get('assistant.month-limit') * 100;
        $spent = $this->credits->spentCents();
        $limit > 0 && $spent >= $limit * 0.8 && $tasks[] = new Task($spent >= $limit ? 'Free AI help has stopped until next month' : 'Free AI help is near its limit', 'US$'.number_format($spent / 100, 2).' of US$'.number_format($limit / 100).' this month.', 'See', '/admin/ai/answers', $spent >= $limit ? 'bad' : 'warn', 2);

        return $tasks;
    }
}
