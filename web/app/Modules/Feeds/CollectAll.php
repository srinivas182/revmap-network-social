<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Console\Command;

final class CollectAll extends Command
{
    protected $signature = 'feeds:collect-addresses';

    protected $description = 'Collect homes from every CRM that gives an address or an FTP folder';

    public function handle(): int
    {
        // Spread over ten minutes, so one CRM is never asked for everything at once.
        foreach (Connection::query()->where('is_on', true)->where(fn ($any) => $any->whereNotNull('collect_from')->orWhereNotNull('ftp'))->pluck('id') as $id) {
            Collect::dispatch($id)->delay(($id * 7) % 600);
        }

        return self::SUCCESS;
    }
}
