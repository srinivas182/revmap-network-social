<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Rewards\Contracts\Earnings;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** From share to earned: each link with how far its people came, and the money, which agrees with the ledger to the cent. */
final readonly class Results
{
    public const PLACES = ['whatsapp' => 'WhatsApp', 'facebook' => 'Facebook', 'message' => 'Message', 'email' => 'Email', 'qr' => 'QR code', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'x' => 'X', 'pinterest' => 'Pinterest', 'member' => 'SRE contact'];

    /** One letter in a link, so it stays short. */
    public const LETTERS = ['w' => 'whatsapp', 'f' => 'facebook', 'm' => 'message', 'e' => 'email', 'q' => 'qr', 'i' => 'instagram', 'l' => 'linkedin', 'x' => 'x', 'p' => 'pinterest', 's' => 'member'];

    public function __construct(private Ledger $ledger, private Earnings $earnings, private Features $features) {}

    /**
     * @return array{rows: list<array{id: int|null, link: string|null, path: string|null, title: string, worked: list<string>, for: string|null, visits: int, people: int, joined: int, steps: array<string, int>, pending: int|null, earned: int|null, events: list<string>, last: string|null}>, pending: int, earned: int, hasMoney: bool}
     */
    public function of(User $user): array
    {
        $links = DB::table('share_links')->where(fn (Builder $any) => $any->where('share_links.user_id', $user->id)->orWhere('by_user_id', $user->id))->join('users', 'users.id', '=', 'share_links.user_id')->leftJoin('share_visits', 'share_visits.link_id', '=', 'share_links.id')
            ->selectRaw('share_links.id, token, path, title, by_user_id, users.name as owner, count(share_visits.id) as visits, count(distinct visitor) as people, max(share_visits.created_at) as last')->groupBy('share_links.id', 'users.name')->get();
        $ids = array_values($links->pluck('id')->all());
        $steps = $this->steps($ids);
        $joined = DB::table('share_joins')->whereIn('link_id', $ids)->selectRaw('link_id, count(*) as total')->groupBy('link_id')->pluck('total', 'link_id');
        // A post is proven once a real person came from that place. The visits of the sharer are never counted.
        $worked = DB::table('share_visits')->whereIn('link_id', $ids)->whereNotNull('place')->distinct()->get(['link_id', 'place'])->groupBy('link_id');
        $hasMoney = $this->features->enabled('rewards.on', $user) || $this->features->enabled('wallet.on', $user);
        [$money, $other, $pending, $earned] = $hasMoney ? $this->money($user) : [[], [], 0, 0];
        $rows = $links->map(fn (stdClass $one): array => [
            'id' => (int) $one->id, 'link' => url("/s/{$one->token}"), 'path' => (string) $one->path, 'title' => (string) $one->title, 'worked' => array_values(($worked[$one->id] ?? collect())->map(fn (stdClass $two): string => self::PLACES[$two->place] ?? '')->filter()->sort()->all()), 'for' => $one->by_user_id === null ? null : (string) $one->owner, 'visits' => (int) $one->visits, 'people' => (int) $one->people, 'joined' => (int) ($joined[$one->id] ?? 0),
            'steps' => array_map(fn (string $step): int => $steps[(int) $one->id][$step] ?? 0, array_combine($some = ['asked', 'booked', 'came', 'bought'], $some)),
            // What a group earns is in the wallet of the group.
            'pending' => ! $hasMoney || $one->by_user_id !== null ? null : ($money[(int) $one->id]['pending'] ?? 0), 'earned' => ! $hasMoney || $one->by_user_id !== null ? null : ($money[(int) $one->id]['earned'] ?? 0), 'events' => $money[(int) $one->id]['events'] ?? [],
            'last' => $one->last === null ? null : CarbonImmutable::parse($one->last)->toIso8601String(),
        ])->sortBy([fn (array $a, array $b): int => [$b['earned'] + $b['pending'], $b['people'], $b['id']] <=> [$a['earned'] + $a['pending'], $a['people'], $a['id']]])->values()->all();

        foreach ($other as $title => $one) {
            $rows[] = ['id' => null, 'link' => null, 'path' => null, 'title' => $title, 'worked' => [], 'for' => null, 'visits' => 0, 'people' => 0, 'joined' => 0, 'steps' => ['asked' => 0, 'booked' => 0, 'came' => 0, 'bought' => 0], ...$one, 'last' => null];
        }

        return ['rows' => array_values($rows), 'pending' => $pending, 'earned' => $earned, 'hasMoney' => $hasMoney];
    }

    /** @return list<array{place: string, label: string, people: int, opened: int}> */
    public function places(User $user): array
    {
        $found = DB::table('share_visits')->join('share_links', 'share_links.id', '=', 'link_id')->where(fn (Builder $any) => $any->where('user_id', $user->id)->orWhere('by_user_id', $user->id))->selectRaw("coalesce(place, '') as place, count(*) as opened, count(distinct visitor) as people")->groupByRaw("coalesce(place, '')")->orderByDesc('people')->get();

        return array_values($found->map(fn (stdClass $one): array => ['place' => (string) $one->place, 'label' => self::PLACES[$one->place] ?? 'Copied or not known', 'people' => (int) $one->people, 'opened' => (int) $one->opened])->all());
    }

    /**
     * How far people came after they opened a link. A link to a home counts only what happened with that home.
     *
     * @param  list<mixed>  $links
     * @return array<int, array<string, int>>
     */
    private function steps(array $links): array
    {
        $found = [];

        foreach (array_chunk($links, 1000) as $some) {
            foreach (DB::table('share_steps as s')->join('share_visits as v', fn ($join) => $join->on('v.visitor', '=', 's.visitor')->on('v.created_at', '<=', 's.created_at')->whereRaw("v.created_at >= s.created_at - interval '".Trail::DAYS." days'"))->join('share_links as l', 'l.id', '=', 'v.link_id')
                ->whereIn('l.id', $some)->whereRaw("(l.path !~ '^/property/' or l.path ~ ('^/property/(.+-)?' || s.listing_id || '$'))")->selectRaw('l.id, s.step, count(distinct s.person) as total')->groupBy('l.id', 's.step')->get() as $one) {
                $found[(int) $one->id][(string) $one->step] = (int) $one->total;
            }
        }

        return $found;
    }

    /** @return array{array<int, array{pending: int, earned: int, events: list<string>}>, array<string, array{pending: int, earned: int, events: list<string>}>, int, int} */
    private function money(User $user): array
    {
        /** @var array<int|string, array{pending: int, earned: int, events: list<string>}> $rows a number is a link, words are something else */
        $rows = [];

        foreach ($this->earnings->of($user->id) as $one) {
            $link = $one['who'] === 'sharer' && $one['home'] !== null ? $this->brought($user->id, $one['home']) : ($one['who'] === 'introducer' && $one['customer'] !== null ? $this->joinedBy($user->id, $one['customer']) : null);
            $key = $link ?? (in_array($one['who'], ['second', 'third'], true) ? 'People that your people brought' : ($one['who'] === 'introducer' ? 'People who joined with my own link' : 'Shared in another way'));
            $was = $rows[$key] ?? ['pending' => 0, 'earned' => 0, 'events' => []];
            $rows[$key] = ['pending' => $was['pending'] + ($one['isReady'] ? 0 : $one['cents']), 'earned' => $was['earned'] + ($one['isReady'] ? $one['cents'] : 0), 'events' => array_slice(array_values(array_unique([...$was['events'], $one['words']])), 0, 5)];
        }

        $sums = $this->ledger->of($user->id);
        [$pending, $earned] = [$sums['pending'] + $sums['check'], $this->ledger->earned($user->id)];
        $rest = ['pending' => $pending - (int) array_sum(array_column($rows, 'pending')), 'earned' => $earned - (int) array_sum(array_column($rows, 'earned'))];

        // The ledger is right. What it holds beside rewards, such as a correction, has its own line, so the sum is always the wallet.
        if ($rest['pending'] !== 0 || $rest['earned'] !== 0) {
            $rows['Corrections and other entries in my wallet'] = [...$rest, 'events' => []];
        }

        return [array_filter($rows, is_int(...), ARRAY_FILTER_USE_KEY), array_filter($rows, is_string(...), ARRAY_FILTER_USE_KEY), $pending, $earned];
    }

    /** The link that brought people to this home: the one to the home itself, or the page they opened before. */
    private function brought(int $userId, int $home): ?int
    {
        $own = DB::table('share_links')->leftJoin('share_visits', 'share_visits.link_id', '=', 'share_links.id')->where('user_id', $userId)->whereRaw('path ~ ?', ["^/property/(.+-)?{$home}$"])->groupBy('share_links.id')->orderByRaw('count(share_visits.id) desc')->orderBy('share_links.id')->value('share_links.id');
        $own ??= DB::table('share_steps')->join('share_visits', 'share_visits.visitor', '=', 'share_steps.visitor')->join('share_links', 'share_links.id', '=', 'link_id')->where('share_links.user_id', $userId)->where('listing_id', $home)->orderBy('share_visits.created_at')->value('share_links.id');

        return $own === null ? null : (int) $own;
    }

    private function joinedBy(int $userId, int $customer): ?int
    {
        $link = DB::table('share_joins')->join('share_links', 'share_links.id', '=', 'link_id')->where('share_joins.user_id', $customer)->where('share_links.user_id', $userId)->value('share_links.id');

        return $link === null ? null : (int) $link;
    }
}
