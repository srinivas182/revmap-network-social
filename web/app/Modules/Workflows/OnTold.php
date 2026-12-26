<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\RecordedEvent;
use Illuminate\Database\Eloquent\Builder;

/** Someone got news: their own workflows may start, and those of whoever runs their agency. */
final readonly class OnTold
{
    public function __construct(private AgencyDirectory $directory, private Start $start) {}

    public function handle(RecordedEvent $event): void
    {
        ['user_id' => $user, 'kind' => $kind, 'key' => $key, 'title' => $title, 'link' => $link] = $event->payload;
        $fit = array_filter(Triggers::all(), fn (Trigger $one): bool => $one->fits($kind, $key, $title));

        if ($fit === []) {
            return;
        }

        $forTeam = array_keys(array_filter($fit, fn (Trigger $one): bool => $one->forTeam));
        $agencies = $forTeam === [] ? [] : $this->directory->of($user);
        $flows = Workflow::query()->with('user')->where('is_on', true)->where(fn (Builder $any) => $any
            ->where(fn (Builder $own) => $own->where(['user_id' => $user, 'is_team' => false])->whereIn('trigger', array_keys($fit)))
            ->when($agencies !== [], fn (Builder $some) => $some->orWhere(fn (Builder $team) => $team->where('is_team', true)->whereIn('agency_id', $agencies)->whereIn('trigger', $forTeam))));

        foreach ($flows->get() as $flow) {
            $this->start->run($flow, "{$user}.{$key}", ['title' => $title, 'link' => $link, 'key' => $key, 'kind' => $kind], $user);
        }
    }
}
