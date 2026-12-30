<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Modules\Pulse\Contracts\HomeTotals;
use Illuminate\Support\Facades\DB;

final class Totals implements HomeTotals
{
    public function of(int $listingId): array
    {
        return DB::table('home_pulses')->where('listing_id', $listingId)->selectRaw('kind, sum(times) as times')->groupBy('kind')->pluck('times', 'kind')->map(fn (mixed $one): int => (int) $one)->all();
    }
}
