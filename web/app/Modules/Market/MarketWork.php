<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class MarketWork implements ProvidesWork
{
    public function waiting(): array
    {
        return array_values(DB::table('market_doubts')->join('market_sales', 'market_sales.id', '=', 'sale_id')->whereNull('decided_at')->orderBy('market_doubts.id')->limit(200)->get(['market_doubts.*', 'address'])
            ->map(fn (stdClass $one): WorkItem => new WorkItem("doubt.{$one->id}", StaffArea::Listings, 'A sale that may be wrong', (string) $one->address, (string) $one->words, '/admin/market', CarbonImmutable::parse($one->created_at), 72, $one->user_id === null ? null : (int) $one->user_id))->all());
    }
}
