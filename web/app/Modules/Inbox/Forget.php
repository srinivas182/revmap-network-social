<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;

/** Old conversations are not kept for ever. */
final class Forget extends Command
{
    protected $signature = 'inbox:forget';

    protected $description = 'Remove conversations nobody has written in for a long time';

    public function handle(Settings $settings, PrivateFiles $files): int
    {
        Thread::query()->where('last_at', '<', now()->subMonths((int) $settings->get('inbox.keep-months')))->chunkById(200, function ($threads) use ($files): void {
            $files->drop(MessageFile::query()->whereHas('message', fn ($query) => $query->whereIn('thread_id', $threads->modelKeys()))->get());
            Thread::query()->whereKey($threads->modelKeys())->delete();
        });

        return self::SUCCESS;
    }
}
