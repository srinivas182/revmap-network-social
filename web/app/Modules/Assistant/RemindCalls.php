<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Console\Command;

final class RemindCalls extends Command
{
    protected $signature = 'assistant:calls';

    protected $description = 'Tell people that the call they booked is soon.';

    public function handle(Booker $booker): void
    {
        foreach (Call::query()->where('status', 'booked')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addHours(2)])->limit(500)->get() as $call) {
            $call->update(['reminded_at' => now()]);
            // Someone who booked just now does not need to hear it twice.
            $call->created_at->lt(now()->subHours(3)) && $booker->remind($call);
        }
    }
}
