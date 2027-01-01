<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Records\Contracts\OwnHomes;
use App\Modules\Search\Contracts\SharedFolders;

/** Finds the home behind "12" or "s5", and only for somebody who may see it. */
final readonly class Places
{
    public function __construct(private PublicHomes $homes, private SharedFolders $folders, private OwnHomes $own) {}

    public function find(User $user, string $at): ?Place
    {
        if (str_starts_with($at, 's')) {
            $seen = SeenHome::query()->find((int) substr($at, 1));

            return $seen !== null && ($seen->user_id === $user->id || ($seen->folder_id !== null && in_array($seen->folder_id, $this->folders->open($user), true))) ? $this->seen($seen, $user) : null;
        }

        $home = ctype_digit($at) ? $this->homes->find((int) $at) : null;

        return $home === null ? null : new Place($at, $home->card, $home->market, $home->id, null, $home->agentId !== null || $home->ownerId !== null);
    }

    public function seen(SeenHome $seen, User $user): Place
    {
        $own = $seen->card_id === null || $seen->user_id !== $user->id ? null : ($this->own->of($user)[$seen->card_id] ?? null);
        // The front of the home: the photo that this person took, or the one of who added it.
        $photo = CheckPhoto::query()->whereIn('check_id', $seen->checks()->where(fn ($any) => $any->where('user_id', $user->id)->orWhere('is_shown', true))->select('id'))->orderByRaw("case when item = 'front' then 0 else 1 end")->orderBy('id')->value('key');

        return new Place("s{$seen->id}", [
            'id' => "s{$seen->id}", 'address' => $seen->address, 'suburb' => $seen->suburb, 'price' => $seen->price ?? '', 'photos' => array_values(array_filter([$own['photo'] ?? null, $photo === null ? null : "/home-check/photos/{$photo}"])), 'isOwn' => $seen->card_id !== null, 'rooms' => $own['rooms'] ?? [], 'house' => $own['house'] ?? null,
            'beds' => $own['beds'] ?? $seen->beds, 'baths' => $own['baths'] ?? $seen->baths, 'cars' => $own['cars'] ?? $seen->cars, 'land' => $own['land'] ?? $seen->land, 'slug' => null, 'link' => $seen->link,
        ], null, null, $seen);
    }

    /** @return list<int> the other people who may read a check of this home */
    public function mates(User $user, Place $place): array
    {
        return match (true) {
            $place->listingId !== null => $this->folders->mates($user, $place->listingId),
            $place->seen?->folder_id === null => [],
            default => $this->folders->companions($user, $place->seen->folder_id),
        };
    }
}
