<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;

final readonly class IdeasGates implements ProvidesGates
{
    public function gates(): array
    {
        $serious = Idea::query()->whereNull('first_id')->whereNotIn('step', ['live', 'notnow'])->whereIn('level', ['critical', 'high'])->count();
        $private = Idea::query()->whereNull('first_id')->whereNotIn('step', ['live', 'notnow'])->where('kind', 'security')->count();

        return [
            new Gate('findings', 'No serious fault is open', $serious + $private === 0, $serious + $private === 0 ? 'None critical, high or about security.' : "{$serious} critical or high, {$private} about security.", 'MCS', '/admin/ideas', order: 42),
        ];
    }
}
