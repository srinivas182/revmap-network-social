<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Illuminate\Console\Command;

final class LookAtTripsCommand extends Command
{
    protected $signature = 'stays:trips';

    protected $description = 'Payments of guests who did not come back, reminders to owners, and the way there';

    public function handle(Trips $trips, Reviews $reviews, Questions $questions): int
    {
        StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'paying')->whereNotNull('session')->where('created_at', '<', now()->subMinutes(3))->limit(200)->get()->each(fn (StayTrip $one): string => $trips->settle($one));
        // Without a page to pay there is nothing to wait for.
        StayTrip::query()->where('status', 'paying')->whereNull('session')->where('created_at', '<', now()->subMinutes(OwnerStripe::HOLD))->delete();
        $this->info("{$trips->look()} trips {$reviews->look()} reviews and {$questions->look()} questions.");

        return self::SUCCESS;
    }
}
