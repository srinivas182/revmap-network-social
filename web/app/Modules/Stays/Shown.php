<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Support\Facades\DB;

/** Counts who looked at a stay and who went on to the owner. Only a number for each day: no names and no addresses. */
final class Shown
{
    /** @param 'seen'|'went' $what */
    public function count(Stay $stay, string $what): void
    {
        $day = ['stay_id' => $stay->id, 'day' => now('Australia/Sydney')->toDateString()];
        DB::table('stay_days')->insertOrIgnore($day);
        DB::table('stay_days')->where($day)->increment($what);
    }
}
