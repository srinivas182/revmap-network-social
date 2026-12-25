<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;
use App\Platform\Settings\Settings;

final readonly class ScaleGates implements ProvidesGates
{
    public function __construct(private Settings $settings) {}

    public function gates(): array
    {
        $last = fn (Kind $kind): ?Trial => Trial::query()->where('kind', $kind)->latest('done_at')->latest('id')->first();
        $speed = $last(Kind::Speed);
        $visitors = $last(Kind::Visitors);
        $restore = $last(Kind::Restore);
        $people = (int) $this->settings->get('scale.launch-people');
        $here = fn (?Trial $one): string => $one === null ? 'Not done yet.' : "Last time on {$one->place}, {$one->done_at->format('j F Y')}.";

        return [
            new Gate('speed', 'Search stays under 0.3 seconds', $speed?->ok === true, $here($speed).' It must be done on the real servers.', 'MCS', '/admin/trials', order: 32),
            new Gate('visitors', 'Tried with '.number_format($people).' people at once', $visitors?->ok === true && $visitors->people >= $people, $visitors === null ? $here(null) : 'The most so far is '.number_format((int) $visitors->people).'. '.$here($visitors), 'MCS', '/admin/trials', order: 33),
            new Gate('restore', 'Everything was built again from a backup', $restore?->ok === true && $restore->done_at->gt(now()->subDays(90)), $here($restore), 'MCS', '/admin/trials', order: 34),
        ];
    }
}
