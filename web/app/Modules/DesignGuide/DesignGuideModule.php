<?php

declare(strict_types=1);

namespace App\Modules\DesignGuide;

use App\Platform\Features\Audience;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;

final class DesignGuideModule extends Module
{
    public function key(): string
    {
        return 'design-guide';
    }

    public function name(): string
    {
        return 'Design guide';
    }

    public function description(): string
    {
        return 'Every approved button, form, chart and table in one place, for the team.';
    }

    public function defaultAudience(): Audience
    {
        return Audience::Team;
    }

    public function menu(): array
    {
        return [new MenuItem('Design guide', '/admin/design-guide', 'design', 70)];
    }
}
