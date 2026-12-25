<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;

final class AdvertsWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('adverts.check-hours');

        return array_values(Advert::query()->where('status', 'waiting')->orWhereNotNull('change')->orderBy('updated_at')->limit(300)->get()->unique(fn (Advert $one): string => ($one->campaign ?? "one-{$one->id}").$one->status)->values()->map(function (Advert $one) use ($hours): WorkItem {
            $isNew = $one->status === 'waiting';

            return new WorkItem("advert.{$one->id}.".($isNew ? 'new' : 'change'), StaffArea::Adverts, $isNew ? 'New advert' : 'Changed advert', $one->business, "{$one->title}. {$one->postcode}, {$one->spot->label()}", "/admin/adverts?postcode={$one->postcode}", CarbonImmutable::parse($one->updated_at), $hours, $one->user_id);
        })->all());
    }
}
