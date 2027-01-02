<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** A home as its owner may follow it, with or without an agent. */
final readonly class SoldHome
{
    /** @param list<string> $missing what it still needs before people can see it */
    public function __construct(
        public int $id, public string $address, public ?string $state, public string $zone, public string $status, public string $statusLabel, public bool $isDraft, public bool $isLive, public bool $isEnded, public string $price,
        public ?string $photo, public int $photos, public ?string $link, public ?int $agentId, public ?int $agencyId, public bool $byOwner, public bool $fromCrm, public array $missing, public bool $needsPackage, public ?int $payBy, public ?int $daysOn, public bool $isRental = false,
    ) {}
}
