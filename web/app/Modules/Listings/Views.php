<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\HomeViews;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class Views implements HomeViews
{
    public function seen(int $listingId, string $visitor): void
    {
        $day = today()->toDateString();
        $isNew = Cache::add('home-view.'.hash_hmac('sha256', "{$listingId}.{$day}.{$visitor}", (string) config('app.key')), 1, now()->addDay());
        DB::statement('insert into listing_views (listing_id, day, people, views) values (?, ?, ?, 1) on conflict (listing_id, day) do update set people = listing_views.people + excluded.people, views = listing_views.views + 1', [$listingId, $day, $isNew ? 1 : 0]);
    }

    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sum = DB::table('listing_views')->where('listing_id', $listingId)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->selectRaw('coalesce(sum(people), 0) as people, coalesce(sum(views), 0) as views')->first();

        return ['people' => (int) ($sum->people ?? 0), 'views' => (int) ($sum->views ?? 0)];
    }

    public function each(int $listingId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('listing_views')->where('listing_id', $listingId)->whereBetween('day', [$from->toDateString(), $to->toDateString()])->pluck('views', 'day')->map(fn (mixed $views): int => (int) $views)->all();
    }

    public function days(int $listingId, int $days): array
    {
        $found = DB::table('listing_views')->where('listing_id', $listingId)->where('day', '>', today()->subDays($days)->toDateString())->pluck('people', 'day');

        return collect(range($days - 1, 0))->mapWithKeys(fn (int $ago): array => [$day = today()->subDays($ago)->toDateString() => (int) ($found[$day] ?? 0)])->all();
    }
}
