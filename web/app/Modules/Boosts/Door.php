<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;

/** Who holds a key: a member, a guest of this home, and the people who sell it. */
final readonly class Door implements EarlyDoor
{
    public function __construct(private Features $features, private HomeOwners $owners, private OpenTimes $homes, private CurrentRole $current) {}

    public function mayOpen(int $listingId, ?int $userId): bool
    {
        $user = $userId === null ? null : User::query()->find($userId);

        if ($user === null) {
            return false;
        }

        return ($this->features->enabled('early.on', $user) && (self::isMember($user->id) || Guest::query()->where(['listing_id' => $listingId, 'user_id' => $user->id])->exists()))
            || $this->sells($user, $listingId);
    }

    public function sells(User $user, int $listingId): bool
    {
        return $this->owners->sells($user->id, $listingId) || $this->homes->mayRun($user, $this->current->get(), $listingId);
    }

    public static function isMember(int $userId): bool
    {
        return Pass::query()->where('user_id', $userId)->where('ends_at', '>', now())->exists();
    }
}
