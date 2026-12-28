<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

/** Sellers and investors who wait for an agent. */
final readonly class ReferralsWork implements ProvidesWork
{
    public function __construct(private Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('referrals.hours');

        return array_values(Referral::query()->where('step', 'new')->orderBy('id')->limit(200)->get()->map(fn (Referral $one): WorkItem => new WorkItem("referral.{$one->id}", StaffArea::People, 'Lead', "{$one->kind->label()}: {$one->name}", $one->place() === '' ? 'Find an agent' : "Find an agent for {$one->place()}", "/admin/referrals?open={$one->id}", $one->created_at, $hours, $one->user_id))->all());
    }
}
