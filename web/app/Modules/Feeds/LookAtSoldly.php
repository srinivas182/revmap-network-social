<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class LookAtSoldly extends Command
{
    protected $signature = 'feeds:soldly';

    protected $description = 'Ask Soldly what changed, for every account whose turn it is';

    public function handle(Soldly $soldly): int
    {
        $soldly->isReady() && SoldlyAccount::query()->where('state', '!=', 'ended')->where('next_at', '<=', now())->orderBy('next_at')->limit(1000)->pluck('connection_id')->each(fn (int $id) => PullSoldly::dispatch($id));
        DB::table('feed_soldly_news')->where('created_at', '<', now()->subDays(3))->delete();

        return self::SUCCESS;
    }
}
