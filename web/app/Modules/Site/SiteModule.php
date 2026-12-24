<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Platform\Features\Feature;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\StaffArea;

final class SiteModule extends Module
{
    public function key(): string
    {
        return 'site';
    }

    public function name(): string
    {
        return 'Public website';
    }

    public function description(): string
    {
        return 'The front page and the pages of homes, agents, agencies and suburbs.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [new Feature('site.public', 'The public website', 'Off shows the "opens soon" page. On shows the front page, property, agent, agency and suburb pages, and lets search engines in.')];
    }

    public function menu(): array
    {
        return [new MenuItem('Website pages', '/admin/pages', 'pages', 24, StaffArea::Pages)];
    }

    public function answers(): string
    {
        return SiteAnswers::class;
    }
}
