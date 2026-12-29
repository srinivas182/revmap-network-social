<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\AgentHomes;

final readonly class HomesOfAgent implements AgentHomes
{
    public function of(int $agentId, bool $isRental): array
    {
        return array_values(Listing::query()->where('is_rental', $isRental)->where(fn ($any) => $any->where('agent_id', $agentId)->orWhereJsonContains('with_agents', $agentId))->where('by_owner', false)
            ->whereIn('status', [Status::Active->value, Status::ComingSoon->value, Status::UnderOffer->value])->whereNull('held_at')->latest('id')->limit(200)->get()->filter(fn (Listing $one): bool => $one->isShown())
            ->map(fn (Listing $one): array => ['id' => $one->id, 'address' => $one->show_address ? $one->address() : "{$one->category} in {$one->suburb}", 'price' => $one->priceLabel()])->all());
    }
}
