<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Platform\Events\RecordedEvent;
use Illuminate\Support\Facades\DB;

final class OnAccountErased
{
    public function handle(RecordedEvent $event): void
    {
        $user = (int) $event->payload['user_id'];
        SavedSearch::query()->where('user_id', $user)->delete();
        Folder::query()->where('user_id', $user)->get()->each(function (Folder $folder): void {
            app(FolderFiles::class)->dropAll($folder);
            $folder->delete();
        });
        // What they put in the folder of somebody else, and nobody else saw, goes too.
        FolderFile::query()->where(['user_id' => $user, 'is_shared' => false])->get()->each(fn (FolderFile $file) => app(FolderFiles::class)->drop($file));
        DB::table('saved_homes')->where('user_id', $user)->update(['user_id' => null]);
    }
}
