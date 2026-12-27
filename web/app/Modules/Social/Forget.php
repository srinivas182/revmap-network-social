<?php

declare(strict_types=1);

namespace App\Modules\Social;

use Illuminate\Console\Command;

final class Forget extends Command
{
    protected $signature = 'social:forget';

    protected $description = 'Remove old lines about social posts, and keys that ended';

    public function handle(): int
    {
        SocialPost::query()->where('created_at', '<', now()->subMonths(6))->delete();
        Account::query()->where(fn ($any) => $any->where('ends_at', '<', now()->subDays(60))->orWhere('broken_at', '<', now()->subDays(60)))->delete();

        return self::SUCCESS;
    }
}
