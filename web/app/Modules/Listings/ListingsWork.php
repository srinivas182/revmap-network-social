<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ListingsWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $rows = DB::table('listing_reports')->whereNull('decided_at')->selectRaw('listing_id, min(created_at) as since, count(*) as total, (array_agg(why order by id))[1] as why')->groupBy('listing_id')->orderBy('since')->limit(200)->get();
        $homes = Listing::query()->whereKey($rows->pluck('listing_id'))->get()->keyBy('id');

        return array_values($rows->map(fn (stdClass $one): WorkItem => new WorkItem(
            "home.{$one->listing_id}", StaffArea::Listings, 'Reported home', $homes->get($one->listing_id)?->address() ?? 'A home',
            (ReportsController::WHY[$one->why] ?? 'Something else').((int) $one->total > 1 ? ", {$one->total} people" : ''), '/admin/listings/reports', CarbonImmutable::parse($one->since), (int) $this->settings->get('listings.report-hours'),
        ))->all());
    }
}
