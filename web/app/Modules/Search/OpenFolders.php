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

    public function open(User $user): array
    {
        return array_values(Folder::query()->openTo($user)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function choices(User $user): array
    {
        Folder::firstOf($user);

        return array_values(Folder::query()->addableBy($user)->orderBy('id')->limit(60)->get(['id', 'name'])->map(fn (Folder $one): array => ['id' => $one->id, 'name' => $one->name])->all());
    }

    public function choose(User $user, ?int $folderId, ?string $newName = null): ?int
    {
        $name = trim(mb_substr((string) $newName, 0, 60));

        if ($name !== '') {
            Folder::firstOf($user);
            $folder = Folder::query()->where(['user_id' => $user->id, 'name' => $name])->first();

            return $folder === null && Folder::query()->where('user_id', $user->id)->count() >= 50 ? null : ($folder ?? Folder::query()->create(['user_id' => $user->id, 'name' => $name]))->id;
        }

        return $folderId === null ? Folder::firstOf($user)->id : Folder::query()->addableBy($user)->whereKey($folderId)->value('id');
    }

    public function put(User $user, int $folderId, int $listingId): void
    {
        $folder = Folder::query()->addableBy($user)->whereKey($folderId)->value('id') ?? Folder::firstOf($user)->id;
        DB::table('saved_homes')->insertOrIgnore(['folder_id' => $folder, 'listing_id' => $listingId, 'user_id' => $user->id, 'created_at' => now()]);
    }

    public function with(User $user, int $listingId): ?int
    {
        return Folder::query()->where('user_id', $user->id)->whereIn('id', DB::table('saved_homes')->where('listing_id', $listingId)->select('folder_id'))->orderBy('id')->value('id');
    }

    public function companions(User $user, int $folderId): array
    {
        $folder = Folder::query()->openTo($user)->with('people:id')->find($folderId);

        if ($folder === null) {
            return [];
        }

        // Somebody whose time is over, or a folder that is closed, sees nothing any more.
        return array_values(User::query()->whereKey([$folder->user_id, ...$folder->people->modelKeys()])->whereKeyNot($user->id)->get()->filter(fn (User $one): bool => Folder::query()->openTo($one)->whereKey($folderId)->exists())->map(fn (User $one): int => $one->id)->all());
    }

    public function forSale(int $most): array
    {
        return array_values(DB::table('search_homes')->where('market', 'buy')->orderBy('listing_id')->limit($most)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
