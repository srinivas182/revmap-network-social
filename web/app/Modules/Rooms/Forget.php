<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;

final class Forget extends Command
{
    protected $signature = 'rooms:forget';

    protected $description = 'Remove old messages from group rooms';

    public function handle(Settings $settings): int
    {
        $before = now()->subMonths((int) $settings->get('rooms.keep-months'));
        Line::query()->where('created_at', '<', $before)->whereNotIn('id', Room::query()->select('pinned_id')->whereNotNull('pinned_id'))->delete();
        // The words of a removed message are of no use to anyone after a month.
        Line::query()->whereNotNull('removed_at')->where('removed_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }
}
