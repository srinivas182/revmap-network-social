<?php

declare(strict_types=1);

namespace App\Modules\Sellers\Contracts;

use App\Models\User;

/** An agent chooses "Seller Paid": the seller of the home gets the choice of the package, and pays SRE. */
interface SellerPays
{
    /**
     * @param  list<int>  $listingIds
     * @return array<int, array{name: string|null, email: string, asked: bool}> home => its first seller; a home with no seller is not here
     */
    public function sellers(array $listingIds): array;

    /** Asks the seller. One without an account gets an invitation first, and is asked when they join. Gives the name or email of who was asked. */
    public function ask(User $agent, int $listingId, string $address, ?string $email): string;
}
