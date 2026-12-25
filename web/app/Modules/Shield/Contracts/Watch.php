<?php

declare(strict_types=1);

namespace App\Modules\Shield\Contracts;

use App\Models\User;
use Illuminate\Http\Request;

/** Other parts of the platform tell here what looks like an attack. */
interface Watch
{
    /**
     * @param  string|null  $email  kept only as a fingerprint
     * @param  array<string, string|null>  $detail  never a password or a code
     */
    public function note(Sign $what, ?string $email = null, ?User $user = null, array $detail = []): void;

    /** Sign-in is closed for this address for a while. */
    public function isClosed(string $address): bool;

    /** Two letters, from Cloudflare in front of us. Null when it is not in front, because anyone could send that line. */
    public function country(Request $request): ?string;
}
