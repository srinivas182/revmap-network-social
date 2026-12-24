<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The code on the agent's screen. It opens the check-in of one open home, around its own time only. */
final class Door
{
    public function __construct(private readonly OpenTimes $times) {}

    public function code(int $visit): string
    {
        DB::table('visit_doors')->insertOrIgnore(['visit_id' => $visit, 'code' => Str::lower(Str::random(10)), 'created_at' => now()]);

        return (string) DB::table('visit_doors')->where('visit_id', $visit)->value('code');
    }

    public function open(string $code): ?OpenTime
    {
        $visit = DB::table('visit_doors')->where('code', Str::lower($code))->value('visit_id');
        $time = $visit === null ? null : $this->times->find((int) $visit);

        // Early visitors and the last one out can still check in.
        return $time !== null && now()->between($time->start->subHour(), $time->end->addHours(2)) ? $time : null;
    }
}
