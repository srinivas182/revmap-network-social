<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Roles\StaffArea;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Each morning of the pilot the team reads how yesterday was. */
final class MorningCheck extends Command
{
    protected $signature = 'launch:morning';

    protected $description = 'Tell the team how the pilot went yesterday';

    public function handle(Pilot $pilot, Notifier $notifier): int
    {
        $agencies = $pilot->agencies();

        if ($agencies === []) {
            return self::SUCCESS;
        }

        $day = CarbonImmutable::parse(Pilot::today())->subDay();
        $said = PilotDay::query()->where('day', $day)->get();
        $bad = $said->where('mood', 1)->count();
        $title = $bad > 0 ? "Pilot: {$bad} had a bad day" : ($said->isEmpty() ? 'Pilot: nobody told us about yesterday' : 'Pilot: yesterday went well');
        $words = "{$said->count()} answers from {$said->unique('agency_id')->count()} of ".count($agencies).' agencies.';

        foreach (User::query()->where('is_staff', true)->whereNull('suspended_at')->get() as $one) {
            ($one->staff_areas === null || in_array(StaffArea::Switches->value, $one->staff_areas, true)) && $notifier->tell($one, new Alert(AlertKind::Work, "pilot.morning.{$day->toDateString()}", $title, $words, '/admin/launch/pilot'));
        }

        return self::SUCCESS;
    }
}
