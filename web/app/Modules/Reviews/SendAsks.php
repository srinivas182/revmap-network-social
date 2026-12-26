<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

final class SendAsks extends Command
{
    protected $signature = 'reviews:ask';

    protected $description = 'Asks people how their agent was, and reminds them once';

    public function handle(Desk $desk, Messenger $messenger, Features $features): int
    {
        if (! $messenger->canEmail() || ! $features->enabled('module.reviews', null)) {
            return self::SUCCESS;
        }

        $open = fn () => Ask::query()->with(['agent', 'person'])->whereNull('stopped_at')->whereNotNull('send_on');
        $open()->whereNull('sent_at')->where('send_on', '<=', today('Australia/Melbourne')->toDateString())->where('send_on', '>', today()->subDays(30))->limit(500)->get()->each(fn (Ask $ask) => $desk->send($ask, false));
        $open()->whereDoesntHave('review')->whereNull('reminded_at')->whereBetween('sent_at', [now()->subDays(21), now()->subDays(7)])->limit(500)->get()->each(fn (Ask $ask) => $desk->send($ask, true));

        return self::SUCCESS;
    }
}
