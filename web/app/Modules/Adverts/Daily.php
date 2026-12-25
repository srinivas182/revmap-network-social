<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class Daily extends Command
{
    protected $signature = 'adverts:daily';

    protected $description = 'Let adverts go on, remind people before their advert ends, and tell the next in line about a free place';

    public function handle(Desk $desk, Renewals $renewals): int
    {
        $renewals->run();

        Advert::query()->where('status', 'live')->whereNotNull('user_id')->where('renews', false)->whereNull('reminded_at')->whereBetween('ends_on', [today()->toDateString(), today()->addDays(7)->toDateString()])->each(function (Advert $advert) use ($desk): void {
            // Someone who has already bought the next months is not asked again.
            $hasNext = Advert::query()->where(['user_id' => $advert->user_id, 'postcode' => $advert->postcode, 'spot' => $advert->spot->value])->whereIn('status', ['live', 'waiting'])->where('starts_on', '>', $advert->ends_on->toDateString())->exists();
            $advert->update(['reminded_at' => now()]);
            $hasNext || $desk->tell($advert, "Your advert ends on {$advert->ends_on->format('j F')}", "{$advert->business} has shown in {$advert->postcode}. Keep your place with one press, before someone else takes it.", 'Keep my place', "/my-adverts/new?again={$advert->id}");
        });

        // One person for each free place, and two days to answer before the next hears of it.
        foreach (DB::table('advert_waits')->select('postcode', 'spot')->distinct()->get() as $one) {
            $line = DB::table('advert_waits')->where(['postcode' => $one->postcode, 'spot' => $one->spot]);
            $room = Room::first($one->postcode, Spot::from((int) $one->spot), 30);

            if ((clone $line)->where('told_at', '>', now()->subDays(2))->exists() || $room['from']->gt(today()->addDays(7))) {
                continue;
            }

            $next = (clone $line)->whereNull('told_at')->orderBy('id')->first();
            $user = $next === null ? null : User::query()->whereKey($next->user_id)->first();

            if ($next !== null && $user !== null) {
                DB::table('advert_waits')->where('id', $next->id)->update(['told_at' => now()]);
                $desk->write($user, "A place is free in {$one->postcode}", Spot::from((int) $one->spot)->label()." has room from {$room['from']->format('j F')}. You are first in line for two days.", 'Take the place', "/my-adverts/new?postcode={$one->postcode}&spot={$one->spot}");
            }
        }

        DB::table('advert_waits')->where('told_at', '<', now()->subDays(14))->delete();
        Advert::query()->where('status', 'unpaid')->where('updated_at', '<', now()->subDays(30))->whereNull('picture')->delete();

        return self::SUCCESS;
    }
}
