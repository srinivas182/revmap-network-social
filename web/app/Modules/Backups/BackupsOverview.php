<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use App\Platform\Overview\Kpi;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;

final class BackupsOverview implements ProvidesOverview
{
    public function __construct(private readonly Backups $backups) {}

    public function kpis(): array
    {
        $last = $this->backups->lastGood();

        return [new Kpi(
            'Last backup',
            $last === null ? 'None yet' : $last->created_at->diffForHumans(),
            match ($last?->verify_ok) {
                true => 'Restored and matched', false => 'Restore test failed', null => 'Restore not tested yet'
            },
            match ($last?->verify_ok) {
                true => 'good', false => 'bad', null => 'warn'
            },
            '/admin/backups', order: 50,
        )];
    }

    public function tasks(): array
    {
        return $this->backups->lastGood()?->verify_ok === false
            ? [new Task('A backup could not be restored', 'Make a new one and check it.', 'Open', '/admin/backups', 'bad', 1)]
            : [];
    }
}
