<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** A home as someone who visits it, or runs the visit, needs it. */
final readonly class VisitHome
{
    /**
     * @param  string  $address  what the public may see: only the suburb when the address is hidden
     * @param  string  $host  who runs the visit, in the words a visitor reads
     * @param  bool  $isOpen  still for sale or rent, and public or in Early Access
     * @param  list<int>  $withAgents  the other agents of the home, in order
     * @param  bool  $isSoon  Coming soon: people without Early Access see the home, and no days
     * @param  bool  $isBusiness  a shop, an office or another place for a business
     * @param  bool  $isEarly  only for people with a key, so ask the EarlyDoor first
     */
    public function __construct(
        public int $id, public string $address, public string $fullAddress, public string $zone, public string $host, public ?int $agentId, public ?int $agencyId,
        public ?string $phone, public string $price, public bool $isRental, public bool $isOpen, public bool $fromCrm, public string $link, public bool $isEarly = false, public array $withAgents = [], public bool $isSoon = false, public bool $isBusiness = false,
    ) {}
}
