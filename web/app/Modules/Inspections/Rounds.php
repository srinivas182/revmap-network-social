<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use Illuminate\Console\Command;

final class Rounds extends Command
{
    protected $signature = 'inspections:rounds';

    protected $description = 'Remind visitors, and ask agents to thank the people who came';

    public function handle(OpenTimes $times, Post $post): int
    {
        // Someone who books for this afternoon has just had an email about it.
        foreach (Booking::query()->where('status', 'booked')->whereNull('came_at')->whereNull('reminded_at')->whereBetween('starts_at', [now()->addHours(2), now()->addHours(24)])->where('created_at', '<', now()->subHours(6))->limit(1000)->get() as $one) {
            $one->update(['reminded_at' => now()]);
            $home = $times->home($one->listing_id);
            $home === null || $post->reminder($one, $home);
        }

        foreach (Booking::query()->where('status', 'booked')->whereNull('came_at')->whereNull('texted_at')->whereNotNull('phone')->whereNotNull('agreed')->whereBetween('starts_at', [now(), now()->addHours(2)])->where('created_at', '<', now()->subHours(2))->limit(1000)->get() as $one) {
            $home = $times->home($one->listing_id);
            $home !== null && $post->text($one, $home) && $one->update(['texted_at' => now()]);
        }

        $came = Booking::query()->whereNotNull('came_at')->whereNotNull('agreed')->whereNotNull('email')->whereNull('thanked_at')->whereNull('agent_told_at')->whereNotNull('agent_id')->whereBetween('ends_at', [now()->subDays(2), now()->subMinutes(10)])->limit(2000)->get();

        foreach ($came->groupBy('agent_id') as $agent => $some) {
            // One email for the whole day, after the last open home of this agent.
            if (array_filter($times->busy((int) $agent), fn (array $one): bool => $one[0]->lt(now()->addHours(3))) !== []) {
                continue;
            }

            Booking::query()->whereKey($some->modelKeys())->update(['agent_told_at' => now()]);
            $user = User::query()->whereKey($agent)->first();
            $user === null || $post->followUp($user, $some->count());
        }

        return self::SUCCESS;
    }
}
