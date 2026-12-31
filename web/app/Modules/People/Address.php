<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\People\Contracts\HomeAddress;
use App\Platform\Roles\Role;

final readonly class Address implements HomeAddress
{
    /** Their address is an office, and stands under their emails. */
    public const WORK = [Role::Agent, Role::Agency, Role::PropertyManager, Role::BuyersAgent, Role::Staff, Role::Advertiser];

    public function of(int $userId): ?array
    {
        $line = trim((string) AgentProfile::query()->find($userId)?->address);

        // The profile keeps one line, such as "1 Bay Road, Geelong VIC 3220".
        return preg_match('/^(.*?),\s*([^,]+?)\s+(VIC|NSW|QLD|WA|SA|TAS|ACT|NT)\s+(\d{4})$/i', $line, $found) === 1
            ? ['address' => $found[1], 'suburb' => $found[2], 'state' => strtoupper($found[3]), 'postcode' => $found[4]] : null;
    }

    public function learn(int $userId, string $street, string $suburb, string $state, string $postcode): void
    {
        $line = trim($street).', '.trim("{$suburb} {$state} {$postcode}");

        if (trim($street) === '' || trim($suburb) === '' || mb_strlen($line) > 160 || self::works($userId) || trim((string) AgentProfile::query()->find($userId)?->address) !== '') {
            return;
        }

        AgentProfile::query()->updateOrCreate(['user_id' => $userId], ['address' => $line]);
    }

    public static function works(int $userId): bool
    {
        return Membership::query()->where(['user_id' => $userId, 'status' => 'active'])->whereIn('role', self::WORK)->exists();
    }
}
