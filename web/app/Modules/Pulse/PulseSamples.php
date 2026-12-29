<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Models\User;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** Three weeks of visitors for the homes of the sample agent, so the report has something to show. */
final class PulseSamples implements AddsSamples, ProvidesSamples
{
    public function order(): int
    {
        return 95;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $agent = User::query()->where('email', 'agent'.Cast::DOMAIN)->value('id');

        if ($agent === null || DB::table('home_pulses')->exists()) {
            return;
        }

        $people = User::query()->whereIn('email', array_map(fn (string $one): string => $one.Cast::DOMAIN, ['buyer', 'buyer2', 'renter', 'socialiser']))->orderBy('id')->pluck('id')->all();
        $plan = [['view', 'photos', 'plan', 'times', 'save', 'call'], ['view', 'photos', 'video', 'map'], ['view', 'photos', 'map', 'share'], ['view', 'photos']];
        $rows = [];

        foreach (DB::table('listings')->where('agent_id', $agent)->where('status', 'active')->orderBy('id')->limit(4)->pluck('id') as $place => $home) {
            for ($ago = 20; $ago >= 0; $ago--) {
                $day = today()->subDays($ago)->toDateString();

                foreach (['view' => 5, 'photos' => 3, 'map' => 1, 'plan' => 1, 'times' => 1] as $kind => $times) {
                    $rows[] = ['listing_id' => $home, 'user_id' => null, 'kind' => $kind, 'way' => '', 'day' => $day, 'hour' => 9 + ($ago * 5 + $times) % 12, 'times' => max(1, $times - $place + $ago % 3)];
                }

                if ($ago % 4 === 0) {
                    $rows[] = ['listing_id' => $home, 'user_id' => null, 'kind' => 'share', 'way' => ['facebook', 'whatsapp', 'email', 'link'][intdiv($ago, 4) % 4], 'day' => $day, 'hour' => 19, 'times' => 1 + $ago % 2];
                }
            }

            // The counter of visits must tell the same story as the rest of the report.
            for ($ago = 20; $ago >= 0; $ago--) {
                $views = max(3, 14 - 2 * $place + ($ago * 7) % 6);
                DB::statement('insert into listing_views (listing_id, day, people, views) values (?, ?, ?, ?) on conflict (listing_id, day) do update set people = listing_views.people + excluded.people, views = listing_views.views + excluded.views', [$home, today()->subDays($ago)->toDateString(), intdiv($views * 2, 3), $views]);
            }

            foreach ($people as $at => $person) {
                foreach ($plan[$at] ?? [] as $step => $kind) {
                    $rows[] = ['listing_id' => $home, 'user_id' => $person, 'kind' => $kind, 'way' => $kind === 'share' ? 'whatsapp' : '', 'day' => today()->subDays(($at + $step) % 6)->toDateString(), 'hour' => 18 + $step % 4, 'times' => 1 + ($step % 2)];
                }
            }
        }

        DB::table('home_pulses')->insertOrIgnore($rows);
    }
}
