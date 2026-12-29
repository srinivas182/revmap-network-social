<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Search\Contracts\HomeFolders;
use Illuminate\Support\Facades\DB;

final readonly class FolderOfHome implements HomeFolders
{
    public function __construct(private FolderFiles $files) {}

    public function put(User $user, int $listingId, string $name, array $papers): int
    {
        return DB::transaction(function () use ($user, $listingId, $name, $papers): int {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["folder.{$user->id}.{$listingId}"]);
            // Somebody may have made a folder with only this home in it. That one is used, so there are never two.
            $folder = Folder::query()->where(['user_id' => $user->id, 'home_id' => $listingId])->first()
                ?? Folder::query()->where('user_id', $user->id)->whereNull('home_id')->whereIn('id', DB::table('saved_homes')->select('folder_id')->groupBy('folder_id')->havingRaw('count(*) = 1 and max(listing_id) = ?', [$listingId]))
                    ->whereKeyNot(Folder::firstOf($user)->id)->oldest('id')->first()
                ?? new Folder(['user_id' => $user->id, 'name' => mb_substr($name, 0, 60), 'about' => 'The home and its documents']);
            $folder->fill(['home_id' => $listingId])->save();
            DB::table('saved_homes')->insertOrIgnore(['folder_id' => $folder->id, 'listing_id' => $listingId, 'user_id' => $user->id, 'created_at' => now()]);
            $here = FolderFile::query()->where('folder_id', $folder->id)->whereNotNull('source')->pluck('source')->all();

            foreach ($papers as $one) {
                in_array($one['source'], $here, true) || $this->files->copy($folder, $user, $one);
            }

            return $folder->id;
        });
    }
}
