<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

interface PublicHomes
{
    /** Null when nobody may see it, such as a draft or a home that was withdrawn. */
    public function find(int $id): ?PublicHome;

    /** @return list<int> the next homes people can see, after this number */
    public function after(int $id, int $most): array;
}
