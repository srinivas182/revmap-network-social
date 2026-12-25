<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Listings\Contracts\OwnerHomes;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

final readonly class SellersWork implements ProvidesWork
{
    public function __construct(private Settings $settings, private OwnerHomes $homes) {}

    public function waiting(): array
    {
        $hours = (int) $this->settings->get('sellers.hours');
        $proofs = Proof::query()->with('card')->where('status', 'waiting')->orderBy('created_at')->limit(200)->get()->map(fn (Proof $one): WorkItem => new WorkItem("proof.{$one->id}", StaffArea::Listings, 'Papers of an owner', $one->card->address(), 'Is the home theirs?', "/admin/sellers/proofs/{$one->id}", $one->created_at, $hours, $one->user_id))->all();

        // The owner and the agent parted, and the agent's CRM still sends the home.
        $ended = Ask::query()->with('card')->where('status', 'ended')->whereNotNull('listing_id')->whereBetween('ended_at', [now()->subDays(60), now()->subDays(3)])->limit(200)->get();
        $homes = $this->homes->of(array_values($ended->pluck('listing_id')->unique()->all()));
        $left = $ended->filter(fn (Ask $one): bool => ($home = $homes[$one->listing_id ?? 0] ?? null) !== null && $home->isLive && $home->agentId === $one->agent_id)->map(fn (Ask $one): WorkItem => new WorkItem("parted.{$one->id}", StaffArea::Listings, 'Still on the site', $one->card->address(), 'The owner ended with this agent, and the home is still here.', '/admin/listings', $one->ended_at ?? $one->created_at, 24 * 4))->all();

        return [...array_values($proofs), ...array_values($left)];
    }
}
