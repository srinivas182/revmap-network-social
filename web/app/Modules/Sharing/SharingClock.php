<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Files\Contracts\FileStore;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SharingClock extends Command
{
    protected $signature = 'sharing:clock';

    protected $description = 'Delete reels that are older than they need to be';

    public function handle(FileStore $files, Settings $settings): int
    {
        $old = DB::table('share_reels')->where('created_at', '<', now()->subDays((int) $settings->get('sharing.reels-keep')))->orderBy('id')->limit(2000)->get(['id', 'place', 'path']);

        foreach ($old as $one) {
            $one->path === null || rescue(fn () => $files->delete((string) $one->place, (string) $one->path));
            DB::table('share_reels')->where('id', $one->id)->delete();
        }

        $this->info("{$old->count()} reels deleted.");

        return self::SUCCESS;
    }
}
