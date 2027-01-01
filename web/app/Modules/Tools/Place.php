<?php

declare(strict_types=1);

namespace App\Modules\Tools;

/** One home to look at: a listing on SRE, or a home from somewhere else. "12" is a listing, "s5" is not. */
final readonly class Place
{
    /**
     * @param  array<string, mixed>  $card  what a small card shows
     * @param  string|null  $market  buy, rent, sold or let; null for a home from somewhere else
     */
    public function __construct(public string $at, public array $card, public ?string $market, public ?int $listingId, public ?SeenHome $seen, public bool $mayTell = false) {}

    /** @return array<string, int> */
    public function keys(): array
    {
        return $this->seen === null ? ['listing_id' => (int) $this->listingId] : ['seen_id' => $this->seen->id];
    }
}
