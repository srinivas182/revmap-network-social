<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Once a year, SRE adds the new list of schools here. */
final class AdminSchoolsController
{
    public function index(): Response
    {
        $schools = DB::table('place_schools');

        return Inertia::render('places/schools', [
            'total' => (clone $schools)->count(), 'loadedAt' => ($at = (clone $schools)->max('loaded_at')) === null ? null : CarbonImmutable::parse($at)->toDateString(),
            'states' => (clone $schools)->selectRaw('state, count(*) as total')->groupBy('state')->orderByDesc('total')->pluck('total', 'state'), 'government' => (clone $schools)->where('sector', 'government')->count(),
            'zones' => DB::table('place_school_zones')->distinct()->count('school'), 'zoneYear' => DB::table('place_school_zones')->max('year'),
            // A government school whose zone has the same name. The others still show homes close by.
            'matched' => (clone $schools)->whereExists(fn (Builder $zone) => $zone->from('place_school_zones')->whereColumn('place_school_zones.state', 'place_schools.state')->whereRaw('lower(school) = lower(name)'))->count(),
        ]);
    }

    public function store(Request $request, SchoolList $list, Audit $audit): RedirectResponse
    {
        $file = $request->validate(['file' => ['required', 'file', 'extensions:csv', 'max:20480']], ['file.extensions' => 'Choose a file that ends in .csv'])['file'];

        try {
            $total = $list->load($file->getRealPath());
        } catch (RuntimeException $problem) {
            throw ValidationException::withMessages(['file' => $problem->getMessage()]);
        }

        $audit->record('schools.loaded', 'places', after: ['schools' => $total]);

        return back()->with('message', number_format($total).' schools are ready.');
    }
}
