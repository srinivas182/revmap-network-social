<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Illuminate\Database\Eloquent\Builder;

final readonly class OffersWork implements ProvidesWork
{
    public function __construct(private OpenTimes $homes) {}

    public function waiting(): array
    {
        return array_values(Offer::query()->with('round')->whereNotNull('flag')->whereNull('cleared_at')->whereHas('round', fn (Builder $one) => $one->where('status', 'open'))->orderBy('id')->limit(200)->get()->map(fn (Offer $one): WorkItem => new WorkItem("offer.{$one->id}", StaffArea::Listings, 'An offer to look at', $this->homes->home($one->round->listing_id)->fullAddress ?? 'A home', (string) $one->flag, '/admin/offers', $one->created_at, 4, $one->user_id))->all());
    }
}
