<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** What anyone may see of one home. Hidden prices and hidden addresses are already left out. */
final readonly class PublicHome
{
    /**
     * @param  string  $market  buy, rent, sold or let
     * @param  int|null  $price  the price, weekly rent or sold price; null when none may be used
     * @param  list<string>  $features
     * @param  array<string, mixed>  $card  what a property card shows
     * @param  list<int>  $withAgents  colleagues who sell it together with the agent
     * @param  int|null  $ownerId  the owner, when they sell without an agent
     */
    public function __construct(
        public int $id, public string $market, public string $status, public string $kind, public string $category, public ?int $price,
        public ?int $beds, public ?int $baths, public ?int $cars, public ?int $land,
        public ?string $unit, public ?string $number, public ?string $street, public string $suburb, public string $state, public string $postcode,
        public array $features, public string $words, public ?string $nextVisit, public string $since, public array $card, public ?int $agentId = null, public ?int $agencyId = null, public ?string $endedOn = null, public ?int $ownerId = null, public array $withAgents = [],
        public ?int $floor = null, public bool $isAuction = false, public ?bool $isNew = null,
    ) {}

    /** @param array<string, mixed> $card */
    public function with(array $card): self
    {
        return new self(...[...get_object_vars($this), 'card' => $card]);
    }
}
