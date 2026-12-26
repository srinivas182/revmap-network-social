<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Search\Contracts\SharedFolders;
use Illuminate\Support\Facades\DB;

final class OpenFolders implements SharedFolders
{
    public function keep(User $user, int $listingId): void
    {
        if (DB::table('search_homes')->where('listing_id', $listingId)->exists() && ! in_array($listingId, $this->homes($user, 1000), true)) {
            DB::table('saved_homes')->insertOrIgnore(['folder_id' => Folder::firstOf($user)->id, 'listing_id' => $listingId, 'user_id' => $user->id, 'created_at' => now()]);
        }
    }

    public function mates(User $user, int $listingId): array
    {
        $folders = Folder::query()->openTo($user)->whereIn('id', DB::table('saved_homes')->where('listing_id', $listingId)->select('folder_id'))->with('people:id')->get();

        return array_values($folders->flatMap(fn (Folder $one): array => [$one->user_id, ...$one->people->modelKeys()])->unique()->reject(fn (mixed $id): bool => $id === $user->id)->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function homes(User $user, int $most): array
    {
        return array_values(DB::table('saved_homes')->whereIn('folder_id', Folder::query()->openTo($user)->select('id'))->orderByDesc('id')->limit($most)->pluck('listing_id')->unique()->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function forSale(int $most): array
    {
        return array_values(DB::table('search_homes')->where('market', 'buy')->orderBy('listing_id')->limit($most)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
