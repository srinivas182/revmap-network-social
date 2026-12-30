<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

final class Rounds extends Command
{
    public function __construct(private readonly Features $features, private readonly Messenger $messenger)
    {
        parent::__construct();
    }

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

        $this->news($times, $post);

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

    /** By day only, in small groups. Somebody who said "not for me" hears nothing. */
    private function news(OpenTimes $times, Post $post): void
    {
        $week = now()->subDays(7);

        if (! $this->features->enabled('inspections.weekly') || ! $this->messenger->canEmail() || now('Australia/Melbourne')->hour < 9 || now('Australia/Melbourne')->hour >= 18) {
            return;
        }

        // The last visit of a person to a home counts, so two visits are not two emails.
        $all = Booking::query()->whereNotNull('came_at')->where('came_at', '<=', $week)->whereNotNull('email')->whereNotNull('agreed')->whereNull(['quiet_at', 'cleared_at'])
            ->where(fn (Builder $query) => $query->whereNull('noted_at')->orWhere('noted_at', '<=', $week))->where(fn (Builder $query) => $query->whereNull('feedback')->orWhereRaw("feedback->>'like' <> 'no'"))
            ->whereNotExists(fn ($query) => $query->from('bookings as later')->whereColumn('later.listing_id', 'bookings.listing_id')->whereColumn('later.email', 'bookings.email')->whereColumn('later.id', '>', 'bookings.id'))
            ->orderBy('id')->limit(200)->get();

        foreach ($all as $one) {
            $one->update(['noted_at' => now()]);
            $home = $times->home($one->listing_id);

            if ($home === null || ! $home->isOpen) {
                continue;
            }

            $next = array_find($times->next($home->id), fn (OpenTime $time): bool => $time->start->isFuture());
            $post->news($one, $home, $next === null ? null : Booking::when($next->start, $next->end, $home->zone));
        }
    }
}
