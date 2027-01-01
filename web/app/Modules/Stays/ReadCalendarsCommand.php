<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Console\Command;

/** Every 15 minutes: the calendars that were not read for half an hour. One that fails waits two hours. */
final class ReadCalendarsCommand extends Command
{
    protected $signature = 'stays:calendars';

    protected $description = 'Read the calendars of other sites for stays';

    public function handle(): int
    {
        Calendar::query()->whereHas('stay', fn ($query) => $query->whereIn('status', ['live', 'off', 'waiting']))
            ->where(fn ($query) => $query->whereNull('read_at')->orWhere('read_at', '<', now()->subMinutes(28)))
            ->where(fn ($query) => $query->whereNull('failed_at')->orWhere('updated_at', '<', now()->subHours(2)))
            ->orderBy('read_at')->limit(2000)->pluck('id')->each(fn (int $id) => ReadCalendar::dispatch($id));

        return self::SUCCESS;
    }
}
