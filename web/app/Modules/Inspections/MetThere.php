<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Inspections\Contracts\Met;
use Carbon\CarbonImmutable;

final class MetThere implements Met
{
    public function by(int $personId, CarbonImmutable $since): array
    {
        return array_values(Booking::query()->where('person_id', $personId)->whereNotNull('agent_id')->where('came_at', '>', $since)->orderBy('came_at')->limit(200)->get()->map(fn (Booking $one): array => ['home' => (int) $one->listing_id, 'agent' => (int) $one->agent_id, 'at' => $one->came_at ?? now()])->all());
    }
}
