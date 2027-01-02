<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;

final readonly class ListingsFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'Homes';
    }

    public function area(): StaffArea
    {
        return StaffArea::Listings;
    }

    public function find(string $words, int $most): array
    {
        return array_values(Listing::query()->with('agent:id,name')->matching($words)->latest('id')->limit($most)->get()->map(fn (Listing $one): Found => new Found(
            $one->address() ?: 'No address yet', implode(' · ', array_filter([$one->status->label(), $one->priceLabel(), $one->agent?->name])), '/admin/listings?search='.rawurlencode(mb_substr(str_replace(',', '', $one->address()), 0, 80)),
        ))->all());
    }
}
