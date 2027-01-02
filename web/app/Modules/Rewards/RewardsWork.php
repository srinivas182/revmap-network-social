<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;

final class RewardsWork implements ProvidesWork
{
    public function __construct(private readonly Settings $settings) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('rewards.check-hours');

        $asked = Reward::query()->with(['source', 'user:id,name'])->whereNotNull('asked_at')->whereNull('asked_done_at')->orderBy('asked_at')->limit(100)->get()->map(fn (Reward $one): WorkItem => new WorkItem("reward-again.{$one->id}", StaffArea::Money, 'Look again', ($one->user->name ?? 'A closed account').', '.Reward::money($one->left()), (string) $one->asked_words, "/admin/rewards/{$one->id}", $one->asked_at ?? $one->created_at, $hours, $one->user_id));

        return [...array_values($asked->all()), ...array_values(Reward::query()->with(['source', 'user:id,name'])->where('status', 'check')->orderBy('id')->limit(200)->get()->reject(fn (Reward $one): bool => $this->waitsForSeller($one))->map(fn (Reward $one): WorkItem => new WorkItem("reward.{$one->id}", StaffArea::Money, 'Reward', ($one->user->name ?? 'People who shared').', '.Reward::money($one->left()), $one->flags === [] ? $one->source->about : implode(', ', array_map(fn (string $flag): string => Checks::SIGNS[$flag][0] ?? $flag, $one->flags)), "/admin/rewards/{$one->id}", CarbonImmutable::parse($one->ready_on ?? $one->created_at), $hours, $one->user_id))->all())];
    }

    /** The seller has the question. SRE hears of it again when there is something to do. */
    private function waitsForSeller(Reward $one): bool
    {
        return in_array('nobody', $one->flags, true) && GiftAsk::query()->where('listing_id', $one->source->subject_id)->whereNull('given_at')->latest('id')->first()?->needsPerson() === false;
    }
}
