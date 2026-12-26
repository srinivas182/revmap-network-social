<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;
use App\Platform\Samples\Cast;
use Illuminate\Support\Facades\DB;

/** What the test site filled in by itself, and a person must put right before the real opening. */
final class LaunchGates implements ProvidesGates
{
    public function gates(): array
    {
        $open = DB::table('settings')->where('value', json_encode(Cast::APPROVED))->pluck('key')->all();
        $people = DB::table('users')->where('email', 'like', '%'.Cast::DOMAIN)->count();

        return [
            new Gate('launch.names', 'The name of the lawyer is filled in', $open === [], $open === [] ? 'No setting has the words of the test site any more.' : 'The test site wrote its own words here: '.implode(', ', $open).'. Type the name of the lawyer and the date.', 'Wes', '/admin/modules', order: 60),
            new Gate('launch.samples', 'No made-up people or homes', $people === 0, $people === 0 ? 'Only real people are here.' : "{$people} made-up people are here. The command platform:fresh-start takes them away and keeps every setting.", 'MCS', order: 61),
        ];
    }
}
