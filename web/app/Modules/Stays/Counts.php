<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Stays\Contracts\StayCounts;
use Illuminate\Support\Facades\DB;

final class Counts implements StayCounts
{
    public function byPostcode(): array
    {
        $found = [];

        foreach (DB::table('stays')->where('status', 'live')->whereNotNull('postcode')->groupBy('postcode', 'suburb')->selectRaw('postcode, suburb, count(*) as homes')->orderByDesc('homes')->orderBy('suburb')->get() as $one) {
            $found[$one->postcode] = ['suburb' => $found[$one->postcode]['suburb'] ?? (string) $one->suburb, 'homes' => ($found[$one->postcode]['homes'] ?? 0) + (int) $one->homes];
        }

        return $found;
    }
}
