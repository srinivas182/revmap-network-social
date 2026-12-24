<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/**
 * One listing from any CRM, in our own words. Only what the CRM sent is here: a
 * missing field means "no change", never "empty it".
 */
final readonly class IncomingListing
{
    /**
     * @param  array<string, mixed>  $fields  column => value
     * @param  list<array{kind: string, url: string, version: string}>|null  $media  null when the CRM did not mention photos
     * @param  list<array{0: string, 1: string}>|null  $visits  start and end, null when not mentioned
     * @param  list<string>  $notes  things a person should look at
     * @param  bool  $hold  keep a new listing as a draft, because we do not know its status
     * @param  string|null  $source  which CRM link it came by
     * @param  list<string>  $running  the agency's other CRM links that are on: their homes are left alone
     * @param  int|null  $onlyAgent  an agent's own CRM may not take over a colleague's home
     */
    public function __construct(
        public int $agencyId,
        public string $externalId,
        public CarbonImmutable $modifiedAt,
        public string $hash,
        public array $fields,
        public ?array $media = null,
        public ?array $visits = null,
        public array $notes = [],
        public bool $hold = false,
        public ?string $source = null,
        public array $running = [],
        public ?int $onlyAgent = null,
    ) {}
}
