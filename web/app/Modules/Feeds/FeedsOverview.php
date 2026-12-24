<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Str;

final class FeedsOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $tasks = [];
        $failed = Item::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        $files = Message::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();
        $nobody = Item::query()->where('status', 'nobody')->where('created_at', '>=', now()->subDays(7))->distinct()->count('code');

        if ($failed + $files > 0) {
            $tasks[] = new Task('A CRM update did not work', "{$failed} listings and {$files} files in 7 days.", 'Look', '/admin/feeds', 'bad', 2);
        }

        if ($nobody > 0) {
            $tasks[] = new Task("{$nobody} ".Str::plural('agency code', $nobody).' without an agency', 'Listings are waiting. Add the agency to its code.', 'Add', '/admin/feeds', 'warn', 3);
        }

        return $tasks;
    }
}
