<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use Illuminate\Console\Command;

/** After 30 days a room is only a number. */
final class ForgetRooms extends Command
{
    protected $signature = 'meet:forget';

    protected $description = 'Remove the guest and the address of old video rooms';

    public function handle(): int
    {
        Room::query()->where('ends_at', '<', now()->subDays(30))->where(fn ($any) => $any->whereNotNull('guest')->orWhereNotNull('link'))->update(['guest' => null, 'link' => null, 'about' => 'Video call']);

        return self::SUCCESS;
    }
}
