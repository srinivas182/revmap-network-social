<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Access\Contracts\TeamProtection;

final readonly class Team implements TeamProtection
{
    public function __construct(private SecondProofs $proofs) {}

    public function team(): array
    {
        $team = User::query()->where('is_staff', true)->whereNull('suspended_at')->withCount('passkeys')->orderBy('name')->get()->map(function (User $user): array {
            $keys = (int) $user->getAttribute('passkeys_count') > 0;
            $app = $this->proofs->hasApp($user);

            return ['id' => $user->id, 'name' => $user->name, 'ways' => array_keys(array_filter(['Face or fingerprint' => $keys, 'Authenticator app' => $app, 'Password' => $user->password !== null])), 'strong' => $keys || $app, 'seenAt' => $user->last_seen_at?->toIso8601String()];
        })->all();
        usort($team, fn (array $a, array $b): int => $a['strong'] <=> $b['strong']);

        return $team;
    }
}
