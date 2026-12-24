<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Str;

final class AssistantOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $asked = Purse::query()->whereNotNull('asked_at')->count();

        return $asked === 0 ? [] : [new Task("{$asked} ".Str::plural('member', $asked).' asked for more AI credits', 'Add credits or call them.', 'Open', '/admin/ai', 'info', 5)];
    }
}
