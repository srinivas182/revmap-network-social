<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\ProvidesOverview;

/** The own tasks of whoever at HQ opens the page. */
final readonly class TasksOverview implements ProvidesOverview
{
    public function __construct(private Features $features) {}

    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $user = auth()->user();

        return $user instanceof User && $this->features->enabled('module.tasks', $user) ? Due::of($user) : [];
    }
}
