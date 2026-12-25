<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Files\Contracts\FileStore;
use App\Modules\Sharing\Contracts\Post;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Has its own line, so a film never keeps a photo or a code waiting. */
final class MakeReel implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 85;

    public int $backoff = 30;

    public function __construct(public readonly string $mark, public readonly Post $post, public readonly string $link)
    {
        $this->onQueue('reels');
    }

    public function handle(Reel $reel, FileStore $files): void
    {
        $row = DB::table('share_reels')->where(['mark' => $this->mark, 'state' => 'making'])->first(['id', 'token']);

        if ($row !== null) {
            $path = "reels/{$row->token}.mp4";
            $place = $files->put($path, $reel->make($this->post, $this->link), 'video/mp4');
            DB::table('share_reels')->where('id', $row->id)->update(['state' => 'ready', 'place' => $place, 'path' => $path]);
        }
    }

    public function failed(?Throwable $error): void
    {
        DB::table('share_reels')->where('mark', $this->mark)->update(['state' => 'failed']);
    }
}
