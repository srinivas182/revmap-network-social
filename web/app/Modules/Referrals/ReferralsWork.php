<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

/** Leads that SRE passes on, and members who have to choose another agent. */
final readonly class ReferralsWork implements ProvidesWork
{
    public function __construct(private Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('referrals.hours');

        $refused = Referral::query()->refused()->limit(500)->pluck('id')->flip();
        $item = fn (Referral $one, string $words): WorkItem => new WorkItem("referral.{$one->id}", StaffArea::People, 'Lead', "{$one->kind->label()}: {$one->name}", $words, "/admin/referrals?open={$one->id}", $one->created_at, $hours, $one->user_id);

        return array_values(Referral::query()->where('step', 'new')->with(['wish:id,name', 'user:id,name'])->orderBy('id')->limit(200)->get()
            // The member chooses another agent. Only when that takes too long, somebody at SRE calls them.
            ->reject(fn (Referral $one): bool => ($one->wish_id === null || isset($refused[$one->id])) && $one->updated_at->gt(now()->subHours($hours)))
            ->map(fn (Referral $one): WorkItem => $one->wish_id === null || isset($refused[$one->id]) ? $item($one, 'Call '.($one->user->name ?? 'the member').', who has to choose another agent') : $item($one, "Submit it to {$one->wish?->name}"))->all());
    }
}
