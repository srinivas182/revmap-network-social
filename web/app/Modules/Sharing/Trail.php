<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Trail implements ShareTrail
{
    public const COOKIE = 'sre_share';

    public const VISITOR = 'sre_visitor';

    /** A share counts for this many days after the link was opened. */
    public const DAYS = 90;

    public function of(Request $request): ?array
    {
        $token = $request->cookie(self::COOKIE);
        $link = is_string($token) ? DB::table('share_links')->where('token', $token)->first(['id', 'user_id', 'by_user_id']) : null;

        // Nobody earns from their own visit.
        return $link === null || ($link->by_user_id ?? $link->user_id) === $request->user()?->getAuthIdentifier() ? null : ['link' => (int) $link->id, 'user' => (int) $link->user_id];
    }

    public function joined(Request $request, User $user): void
    {
        $token = $request->cookie(self::COOKIE);
        $link = is_string($token) && $user->introduced_by !== null ? DB::table('share_links')->where(['token' => $token, 'user_id' => $user->introduced_by])->value('id') : null;
        $link === null || DB::table('share_joins')->insertOrIgnore(['user_id' => $user->id, 'link_id' => $link, 'created_at' => now()]);
    }

    public function named(array $links): array
    {
        return DB::table('share_links')->whereIn('id', $links)->get(['id', 'title', 'path'])->mapWithKeys(fn (stdClass $one): array => [(int) $one->id => ['title' => (string) $one->title, 'path' => (string) $one->path]])->all();
    }

    public function broughtBy(array $users): array
    {
        return DB::table('share_joins')->join('share_links', 'share_links.id', '=', 'link_id')->whereIn('share_joins.user_id', $users)->pluck('title', 'share_joins.user_id')->map(fn (mixed $title): string => (string) $title)->all();
    }

    public function broughtForGroups(int $userId): array
    {
        return DB::table('share_joins')->join('share_links', 'share_links.id', '=', 'link_id')->join('users', 'users.id', '=', 'share_links.user_id')->where('by_user_id', $userId)->groupBy('users.name')->selectRaw('users.name, count(*) as total')->pluck('total', 'name')->map(fn (mixed $total): int => (int) $total)->all();
    }

    /** A random number in the browser, changed into another number that cannot be turned back. */
    public static function mark(?string $visitor): ?string
    {
        return is_string($visitor) && strlen($visitor) === 40 ? hash_hmac('sha256', $visitor, (string) config('app.key')) : null;
    }

    public static function remember(int $userId, ?string $mark): void
    {
        $mark === null || DB::table('share_devices')->insertOrIgnore(['user_id' => $userId, 'visitor' => $mark, 'created_at' => now()]);
    }

    public function step(int $listingId, string $step, string $person, ?User $user): void
    {
        $cookie = request()->cookie(self::VISITOR);
        $mark = self::mark(is_string($cookie) ? $cookie : null);
        $user === null || self::remember($user->id, $mark);
        $marks = array_unique(array_filter([$mark, ...($user === null ? [] : DB::table('share_devices')->where('user_id', $user->id)->pluck('visitor')->all())]));

        foreach (DB::table('share_visits')->whereIn('visitor', $marks)->where('created_at', '>=', now()->subDays(self::DAYS))->distinct()->pluck('visitor') as $visitor) {
            DB::table('share_steps')->insertOrIgnore(['listing_id' => $listingId, 'step' => $step, 'person' => $person, 'user_id' => $user?->id, 'visitor' => $visitor, 'created_at' => now()]);
        }
    }

    public function follow(int $listingId, string $step, string $person): void
    {
        foreach (DB::table('share_steps')->where(['listing_id' => $listingId, 'person' => $person])->get()->unique('visitor') as $one) {
            DB::table('share_steps')->insertOrIgnore(['listing_id' => $listingId, 'step' => $step, 'person' => $person, 'user_id' => $one->user_id, 'visitor' => $one->visitor, 'created_at' => now()]);
        }
    }

    public function ofHome(int $listingId, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $within = fn (Builder $query, string $column): Builder => $query->when($from !== null, fn (Builder $one) => $one->where($column, '>=', $from))->when($to !== null, fn (Builder $one) => $one->where($column, '<=', $to));

        return [
            'links' => $within(DB::table('share_links')->whereRaw('path ~ ?', ["^/property/([a-z0-9-]*-)?{$listingId}$"]), 'created_at')->count(),
            'people' => $within($this->visits($listingId), 'share_visits.created_at')->distinct()->count('share_visits.visitor'),
        ];
    }

    public function ofHomes(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        // The number of the home stands at the end of its address.
        $ends = DB::table('share_links')->selectRaw("id, substring(path from '([0-9]{1,15})$')::bigint as home")->whereRaw("path ~ '^/property/([a-z0-9-]*-)?[0-9]{1,15}$'");

        return DB::query()->fromSub($ends, 'links')->leftJoin('share_visits', 'share_visits.link_id', '=', 'links.id')->whereIn('links.home', $listingIds)
            ->groupBy('links.home')->selectRaw('links.home, count(distinct links.id) as links, count(distinct share_visits.visitor) as people')->get()
            ->mapWithKeys(fn (stdClass $one): array => [(int) $one->home => ['links' => (int) $one->links, 'people' => (int) $one->people]])->all();
    }

    public function forHome(int $listingId): array
    {
        $steps = DB::table('share_steps')->where('listing_id', $listingId)->orderBy('created_at')->orderBy('id')->get()->groupBy('person');
        $all = $steps->map(function (Collection $some, string $person): ?Brought {
            $last = $some->sortByDesc(fn (stdClass $one): int => (int) array_search($one->step, Brought::STEPS, true))->first();
            $first = $some->first();
            $shares = $first === null ? [] : $this->shares((int) $first->listing_id, array_values(array_unique($some->map(fn (stdClass $one): string => (string) $one->visitor)->all())), CarbonImmutable::parse($first->created_at));

            return $last === null || $shares === [] ? null : new Brought($person, $some->whereNotNull('user_id')->first()?->user_id, self::known($last->step), $shares, CarbonImmutable::parse($last->created_at), $some->reverse()->mapWithKeys(fn (stdClass $one): array => [self::known($one->step) => CarbonImmutable::parse($one->created_at)])->all());
        })->filter()->values();
        $done = DB::table('share_steps')->where('listing_id', $listingId)->distinct()->pluck('visitor')->all();

        // People who only opened a link to this home.
        foreach ($this->visits($listingId)->whereNotIn('share_visits.visitor', $done)->selectRaw('share_visits.visitor, min(share_visits.created_at) as at')->groupBy('share_visits.visitor')->limit(5000)->get() as $one) {
            $shares = array_values(array_filter($this->shares($listingId, [$one->visitor], CarbonImmutable::parse($one->at)->addDays(self::DAYS)), fn (array $share): bool => ! $share['own']));
            $shares === [] || $all->push(new Brought('visitor:'.substr($one->visitor, 0, 16), null, 'opened', $shares, CarbonImmutable::parse($one->at)));
        }

        return array_values($all->all());
    }

    public function broughtLead(int $listingId, int $leadId): ?string
    {
        $steps = DB::table('share_steps')->where(['listing_id' => $listingId, 'person' => "lead:{$leadId}"])->orderBy('created_at')->get();
        $first = $steps->first();
        $shares = $first === null ? [] : array_values(array_filter($this->shares($listingId, array_values(array_unique($steps->map(fn (stdClass $one): string => (string) $one->visitor)->all())), CarbonImmutable::parse($first->created_at)), fn (array $share): bool => ! $share['own']));

        return $shares === [] ? null : User::query()->whereKey($shares[0]['user'])->value('share_code');
    }

    public function busiestHour(int $userId): int
    {
        return (int) DB::query()->fromSub(DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where('user_id', $userId)->where('share_visits.created_at', '>=', now()->subDays(self::DAYS))->selectRaw("count(distinct visitor) as people, link_id, date_trunc('hour', share_visits.created_at) as hour")->groupBy('link_id', 'hour'), 'hours')->max('people');
    }

    public function sharesDeviceWith(int $userId): array
    {
        return array_values(DB::table('share_devices')->whereIn('visitor', DB::table('share_devices')->select('visitor')->where('user_id', $userId))->where('user_id', '<>', $userId)->distinct()->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function numbers(int $userId): array
    {
        $mine = fn (): Builder => DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where('user_id', $userId);
        $steps = DB::table('share_steps')->whereIn('visitor', $mine()->select('visitor'))->whereIn('listing_id', array_slice($this->homes($userId, 1000), 0, 1000))->selectRaw('step, count(distinct person) as total')->groupBy('step')->pluck('total', 'step');
        $people = $mine()->distinct()->count('visitor');

        return [
            'links' => DB::table('share_links')->where('user_id', $userId)->count(), 'people' => $people,
            'days' => $mine()->where('day', '>=', today()->subDays(27)->toDateString())->selectRaw('day::text as day, count(*) as total')->groupBy('day')->pluck('total', 'day')->map(fn (mixed $one): int => (int) $one)->all(),
            'steps' => ['opened' => $people, ...array_map(fn (string $step): int => (int) ($steps[$step] ?? 0), array_combine($more = ['asked', 'booked', 'came', 'bought'], $more))],
        ];
    }

    public function homes(int $userId, int $most): array
    {
        return array_values(DB::table('share_links')->where('user_id', $userId)->whereLike('path', '/property/%')->orderByDesc('id')->limit($most * 3)->pluck('path')->map(fn (mixed $path): int => (int) Str::afterLast(Str::after((string) $path, '/property/'), '-'))->filter()->unique()->take($most)->all());
    }

    public function helpers(int $accountId): array
    {
        return DB::table('share_links')->leftJoin('share_visits', 'share_visits.link_id', '=', 'share_links.id')->where('user_id', $accountId)->whereNotNull('by_user_id')
            ->selectRaw('by_user_id, count(distinct share_links.id) as links, count(distinct visitor) as people')->groupBy('by_user_id')->orderByDesc('people')->orderByDesc('links')->limit(200)->get()
            ->mapWithKeys(fn (stdClass $one): array => [(int) $one->by_user_id => ['links' => (int) $one->links, 'people' => (int) $one->people]])->all();
    }

    public function peoplePerDevice(int $userId): int
    {
        return (int) DB::query()->fromSub(DB::table('share_steps')->whereIn('visitor', DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where('user_id', $userId)->select('visitor'))->selectRaw('count(distinct person) as people, visitor, listing_id')->groupBy('visitor', 'listing_id'), 'devices')->max('people');
    }

    /**
     * Everyone whose link this person opened in the 90 days before. A link to this home counts before a link to another page.
     *
     * @param  list<string>  $visitors
     * @return list<array{user: int, title: string, at: CarbonImmutable, own: bool}>
     */
    private function shares(int $listingId, array $visitors, CarbonImmutable $until): array
    {
        $found = DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->whereIn('visitor', $visitors)->whereBetween('share_visits.created_at', [$until->subDays(self::DAYS), $until])
            ->orderBy('share_visits.created_at')->orderBy('share_visits.id')->get(['share_links.user_id', 'by_user_id', 'path', 'title', 'share_visits.created_at', 'visitor'])->unique('user_id');
        $home = $found->filter(fn (stdClass $one): bool => preg_match("#^/property/(.+-)?{$listingId}$#", $one->path) === 1);
        $some = $home->isEmpty() ? $found : $home;
        $own = DB::table('share_devices')->whereIn('visitor', $visitors)->pluck('user_id')->all();

        return array_values($some->map(fn (stdClass $one): array => ['user' => (int) $one->user_id, 'title' => (string) $one->title, 'at' => CarbonImmutable::parse($one->created_at), 'own' => in_array($one->by_user_id ?? $one->user_id, $own, true)])->all());
    }

    private function visits(int $listingId): Builder
    {
        return DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->whereRaw('path ~ ?', ["^/property/(.+-)?{$listingId}$"]);
    }

    /** @return value-of<Brought::STEPS> */
    private static function known(string $step): string
    {
        return in_array($step, Brought::STEPS, true) ? $step : 'opened';
    }
}
