<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\People\Contracts\Memberships;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Subscriptions\Contracts\Subscribers;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;

/** Who holds a key: agents first, then members and their guests, and always the people who sell the home and whom they invited. */
final readonly class Door implements EarlyDoor
{
    public function __construct(private Features $features, private HomeOwners $owners, private OpenTimes $homes, private CurrentRole $current, private Memberships $directory, private Subscribers $subscribers) {}

    public function mayOpen(int $listingId, ?int $userId): bool
    {
        $user = $userId === null ? null : User::query()->find($userId);

        if ($user === null) {
            return false;
        }

        return ($this->features->enabled('early.on', $user) && ($this->isPro($user) || Guest::query()->where(['listing_id' => $listingId, 'user_id' => $user->id])->exists() || $this->isForMembers($listingId, $user->id)))
            || $this->sells($user, $listingId);
    }

    /** @return list<int> every home that this person may open now. The same rules as mayOpen, without the homes that they sell. */
    public function open(User $user): array
    {
        $homes = Phase::query()->whereIn('listing_id', DB::table('listings')->where('status', 'early_access')->whereNull('held_at')->select('id'))->get();

        if ($this->isPro($user)) {
            return array_values($homes->modelKeys());
        }

        [$guest, $friend, $isMember] = [Guest::query()->where('user_id', $user->id)->pluck('listing_id')->all(), Invite::homesOf($user->id), self::isMember($user->id)];

        return array_values($homes->filter(fn (Phase $one): bool => in_array($one->listing_id, $guest, true) || ($one->step() !== 'agents' && ($isMember || in_array($one->listing_id, $friend, true))))->modelKeys());
    }

    /** Step 2: people who paid for Early Access, and whom they invited. In step 1 the home is for agents and buyers agents only. */
    private function isForMembers(int $listingId, int $userId): bool
    {
        return Phase::query()->find($listingId)?->step() !== 'agents' && (self::isMember($userId) || Invite::query()->where(['listing_id' => $listingId, 'user_id' => $userId])->whereNotNull('accepted_at')->exists());
    }

    /** Agents and buyers agents pay each month, so Early Access is part of it. */
    public function isPro(User $user): bool
    {
        return in_array($user->id, $this->pros([$user->id]), true);
    }

    /**
     * @param  list<int>  $users
     * @return list<int>
     */
    public function pros(array $users): array
    {
        return array_values(array_filter($users, function (int $id): bool {
            foreach ($this->directory->working($id, [Role::Agent, Role::Agency, Role::BuyersAgent]) as $agency) {
                if ($this->subscribers->mayPublish($id, $agency === 0 ? null : $agency)) {
                    return true;
                }
            }

            return false;
        }));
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
