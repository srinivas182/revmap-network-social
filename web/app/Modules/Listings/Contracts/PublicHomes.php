<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

interface PublicHomes
{
    /** Null when nobody may see it, such as a draft or a home that was withdrawn. A home in Early Access is there only for a signed-in person who may see it. */
    public function find(int $id): ?PublicHome;

    /** The number of a home that people can see at this typed address, such as "3/12 Bay Rd, Geelong VIC 3220". A home that hides its address is not named. */
    public function at(string $address): ?int;

    /** A home in Early Access, whoever asks. The caller decides what to show, and to whom. */
    public function early(int $id): ?PublicHome;

    /** @return list<PublicHome> every home in Early Access, the newest first. The caller decides what to show, and to whom. */
    public function allEarly(int $most): array;

    /**
     * Everything the property page shows. Null when nobody may see it.
     *
     * @return array<string, mixed>|null
     */
    public function page(int $id): ?array;

    /** @return list<int> the next homes people can see, after this number */
    public function after(int $id, int $most): array;
}
