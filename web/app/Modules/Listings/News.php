<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\HomeNews;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class News implements HomeNews
{
    private const ZONES = ['QLD' => 'Australia/Brisbane', 'WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin', 'TAS' => 'Australia/Hobart', 'NSW' => 'Australia/Sydney', 'ACT' => 'Australia/Sydney'];

    private const NEW_HOURS = 36;

    private const PRICE_DAYS = 3;

    private const SOLD_DAYS = 3;

    public function today(int $most): array
    {
        [$from, $to] = self::saturday('Australia/Melbourne');
        $cheaper = fn (): Builder => self::open()->whereIn('id', $this->cheaper());

        // A few more than needed: some fall away when the exact words are asked.
        $found = [
            'auction' => $this->withAuction(CarbonImmutable::now(), $most), 'new' => self::open()->where('status', Status::Active->value)->where('published_at', '>=', now()->subHours(self::NEW_HOURS))->orderByDesc('published_at')->limit($most)->pluck('id')->all(),
            'open' => self::open()->whereHas('visits', fn (Builder $one) => $one->whereBetween('starts_at', [$from->subHours(1), $to->addHours(4)]))->orderByDesc('published_at')->limit($most)->pluck('id')->all(),
            'price' => $cheaper()->orderByDesc('updated_at')->limit($most)->pluck('id')->all(), 'sold' => Listing::query()->whereNull('held_at')->where('status', Status::Sold->value)->where('sold_on', '>=', today()->subDays(self::SOLD_DAYS)->toDateString())->orderByDesc('sold_on')->orderByDesc('id')->limit($most)->pluck('id')->all(),
        ];
        $all = [];

        foreach ($found as $kind => $ids) {
            foreach ($ids as $id) {
                $all[] = ['home' => (int) $id, 'kind' => $kind];
            }
        }

        return $all;
    }

    public function of(int $listingId): array
    {
        $home = Listing::query()->with('visits')->whereNull('held_at')->find($listingId);

        if ($home === null || ! $home->status->isPublic()) {
            return [];
        }

        $zone = self::zone($home);
        $words = [];

        if (in_array($home->status, [Status::Sold, Status::Let], true)) {
            return $home->status === Status::Sold ? ['sold' => $home->show_sold_price && $home->sold_price ? 'Sold for $'.number_format($home->sold_price) : 'Sold'] : ['let' => 'Leased'];
        }

        if ($home->status === Status::Active && $home->published_at?->gte(now()->subHours(self::NEW_HOURS))) {
            $words['new'] = 'New on the market';
        }

        [$from, $to] = self::saturday($zone);
        $visit = $home->visits->first(fn (Visit $one): bool => $one->starts_at->betweenIncluded($from, $to) && $one->ends_at->isFuture());

        if ($visit !== null) {
            // A post is read by everyone, and the times are for people who sign in.
            $words['open'] = app(Settings::class)->get('inspections.sign-in') ? 'Open Saturday' : 'Open Saturday, '.$visit->starts_at->setTimezone($zone)->format('g:i a').' to '.$visit->ends_at->setTimezone($zone)->format('g:i a');
        }

        if ($home->show_price && in_array($home->id, $this->cheaper($home->id), true)) {
            $words['price'] = "New price: {$home->priceLabel()}";
        }

        if ($home->auction_at !== null && $home->auction_at->isFuture() && $home->auction_at->setTimezone($zone)->isSameDay(CarbonImmutable::now($zone))) {
            $words['auction'] = 'Auction today, '.$home->auction_at->setTimezone($zone)->format('g:i a');
        }

        return $words;
    }

    public function cheaperSince(int $listingId): ?CarbonImmutable
    {
        $at = isset($this->of($listingId)['price']) ? DB::table('listing_events')->where('listing_id', $listingId)->whereRaw("jsonb_exists(changes::jsonb, 'price')")->max('created_at') : null;

        return $at === null ? null : CarbonImmutable::parse((string) $at);
    }

    public function firstOpen(): array
    {
        $rows = DB::table('listing_visits')->join('listings', 'listings.id', '=', 'listing_id')->where('status', Status::Active->value)->whereNull('held_at')->selectRaw('listing_id, state, min(starts_at) as first')->groupBy('listing_id', 'state')->havingRaw('min(starts_at) between ? and ?', [now()->subDay(), now()->addDay()])->limit(5000)->get();

        return array_values($rows->filter(fn (stdClass $one): bool => ($at = CarbonImmutable::parse($one->first))->isFuture() && $at->setTimezone($zone = self::ZONES[$one->state] ?? 'Australia/Melbourne')->isSameDay(CarbonImmutable::now($zone)))->map(fn (stdClass $one): int => (int) $one->listing_id)->all());
    }

    public function auctions(): array
    {
        return array_values(array_filter($this->withAuction(CarbonImmutable::now(), 5000), fn (int $id): bool => isset($this->of($id)['auction'])));
    }

    public function agents(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $all = [];
        $rows = Listing::query()->toBase()->whereNotNull('agent_id')->where('by_owner', false)
            ->where(fn ($any) => $any->whereBetween('published_at', [$from, $to])->orWhereBetween('sold_on', [$from->toDateString(), $to->toDateString()]))
            ->selectRaw("agent_id, count(*) filter (where published_at between ? and ?) as listed, count(*) filter (where status = 'sold' and sold_on between ? and ?) as sold, count(*) filter (where status = 'let' and sold_on between ? and ?) as let", [$from, $to, ...array_merge(...array_fill(0, 2, [$from->toDateString(), $to->toDateString()]))])->groupBy('agent_id')->get();

        foreach ($rows as $one) {
            $all[(int) $one->agent_id] = ['listed' => (int) $one->listed, 'sold' => (int) $one->sold, 'let' => (int) $one->let];
        }

        return $all;
    }

    public function soldBy(int $sellerId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Listing::query()->whereNull('held_at')->where('by_owner', true)->where('agent_id', $sellerId)->where('status', Status::Sold->value)->whereBetween('sold_on', [$from->toDateString(), $to->toDateString()])->orderByDesc('sold_on')->limit(4)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function done(int $agentId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_values(Listing::query()->whereNull('held_at')->where('by_owner', false)->where('agent_id', $agentId)->whereIn('status', [Status::Sold->value, Status::Let->value])->whereBetween('sold_on', [$from->toDateString(), $to->toDateString()])->orderByDesc('sold_on')->limit(4)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function who(int $listingId): ?array
    {
        $home = Listing::query()->find($listingId);

        return $home === null ? null : ['agent' => $home->by_owner ? null : $home->agent_id, 'isRental' => $home->is_rental, 'publishedAt' => $home->published_at];
    }

    /** @return Builder<Listing> on the market, and seen by everyone */
    private static function open(): Builder
    {
        return Listing::query()->whereNull('held_at')->whereIn('status', [Status::Active->value, Status::ComingSoon->value]);
    }

    /** @return list<int> homes whose price went down in the last days. A price that went up is no news to share. */
    private function cheaper(?int $only = null): array
    {
        $rows = DB::table('listing_events')->when($only !== null, fn ($query) => $query->where('listing_id', $only))->where('created_at', '>=', now()->subDays(self::PRICE_DAYS))->whereRaw("jsonb_exists(changes::jsonb, 'price')")->orderByDesc('id')->limit(2000)->get(['listing_id', 'changes'])->unique('listing_id');

        return array_values($rows->filter(function (stdClass $one): bool {
            [$was, $is] = json_decode((string) $one->changes, true)['price'];

            return is_numeric($was) && is_numeric($is) && $is > 0 && $is < $was;
        })->map(fn (stdClass $one): int => (int) $one->listing_id)->all());
    }

    /** @return list<int> */
    private function withAuction(CarbonImmutable $now, int $most): array
    {
        return array_values(self::open()->whereBetween('auction_at', [$now, $now->addDay()])->orderBy('auction_at')->limit($most)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    /** @return array{CarbonImmutable, CarbonImmutable} this Saturday, or the next one, by the clock of the home */
    private static function saturday(string $zone): array
    {
        $now = CarbonImmutable::now($zone);
        $day = $now->isSaturday() ? $now->startOfDay() : $now->next('Saturday')->startOfDay();

        return [$day, $day->endOfDay()];
    }

    private static function zone(Listing $home): string
    {
        return self::ZONES[(string) $home->state] ?? 'Australia/Melbourne';
    }
}
