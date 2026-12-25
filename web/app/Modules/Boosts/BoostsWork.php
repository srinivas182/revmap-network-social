<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

/** Money for a boost that never ran. */
final readonly class BoostsWork implements ProvidesWork
{
    public function __construct(private OpenTimes $homes) {}

    public function waiting(): array
    {
        return array_values(Boost::query()->where('is_owed', true)->orderBy('id')->limit(200)->get()->map(fn (Boost $one): WorkItem => new WorkItem("boost.{$one->id}", StaffArea::Money, 'Money to give back', $this->homes->home($one->listing_id)->fullAddress ?? 'A home', "{$one->name} was paid, but the home had gone from the site.", '/admin/money', $one->starts_at, 8, $one->user_id))->all());
    }
}
