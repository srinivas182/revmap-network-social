<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Modules\Listings\Contracts\OwnerGate;
use App\Platform\Features\Features;

/** An owner without an agent: SRE has seen the papers, the state is open, and the steps of today are ticked. */
final readonly class Gate implements OwnerGate
{
    public function __construct(private Features $features) {}

    public function missing(int $listingId, ?string $state): array
    {
        $card = Card::query()->with('proofs')->where('listing_id', $listingId)->first();
        $rule = StateRule::query()->find((string) $state);

        return array_keys(array_filter([
            'Proof that the home is yours, checked by SRE' => $card === null || ! $card->isProved(),
            "Selling without an agent is not open in {$state} now" => $rule === null || ! $rule->is_open || ! $this->features->enabled('sellers.alone', auth()->user()),
            'The steps for your state, ticked again, because they changed' => $rule !== null && $rule->is_open && ($card->steps['version'] ?? null) !== $rule->version,
        ]));
    }
}
