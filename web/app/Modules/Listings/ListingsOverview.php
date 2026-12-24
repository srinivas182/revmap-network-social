<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;

final class ListingsOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        $live = Listing::query()->whereIn('status', Status::live())->count();
        $new = Listing::query()->where('published_at', '>=', now()->subDays(7))->count();

        return [new Kpi('Live listings', number_format($live), "{$new} new in 7 days", $new > 0 ? 'good' : 'plain', '/admin/listings', order: 6)];
    }

    public function tasks(): array
    {
        $failed = Media::query()->where('status', 'failed')->where('updated_at', '>=', now()->subDays(7))->count();

        return $failed === 0 ? [] : [new Task("{$failed} photos did not arrive", 'Their listings are live without them.', 'Look', '/admin/listings', 'warn', 4)];
    }
}
