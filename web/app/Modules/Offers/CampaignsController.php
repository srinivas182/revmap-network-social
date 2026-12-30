<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeStages;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Roles\CurrentRole;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Campaign details: every home that was shared or took offers, and what came of it. */
final class CampaignsController
{
    private const EACH = 25;

    public const STATES = ['soon' => 'Starts soon', 'active' => 'Active', 'ended' => 'Ended', 'shared' => 'Shared only'];

    private const SORTS = ['newest', 'oldest', 'ending', 'shares', 'offers'];

    public function __construct(private readonly OpenTimes $homes, private readonly HomeStages $stages, private readonly ShareTrail $trail, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        [$all, $rows, $filters] = $this->read($user, $request);
        $page = min(max(1, $request->integer('page', 1)), max(1, (int) ceil(count($rows) / self::EACH)));
        $shared = array_filter($all, fn (array $one): bool => $one['shares'] > 0);

        return Inertia::render('offers/campaigns', [
            'now' => ['promoted' => count($shared), 'shares' => array_sum(array_column($all, 'shares')), 'live' => count(array_filter($shared, fn (array $one): bool => $one['isLive'])), 'offers' => array_sum(array_column($all, 'offers'))],
            'rows' => array_slice($rows, ($page - 1) * self::EACH, self::EACH), 'found' => count($rows), 'all' => count($all), 'page' => $page, 'each' => self::EACH, 'filters' => $filters, 'states' => self::STATES,
        ]);
    }

    public function download(#[CurrentUser] User $user, Request $request): StreamedResponse
    {
        return Sheet::download('sre-campaigns.csv', ['Property ID', 'Address', 'Launch', 'End date', 'Campaign status', 'Shares', 'People from shares', 'Offers'], array_map(fn (array $one): array => [$one['home'], $one['address'], $one['launch'], $one['ends'], self::STATES[$one['state']], $one['shares'], $one['people'], $one['offers']], $this->read($user, $request)[1]));
    }

    private function day(CarbonImmutable $at): string
    {
        return $at->setTimezone('Australia/Melbourne')->toDateString();
    }

    /**
     * @return array{list<array{home: int, round: int|null, address: string, launch: string|null, ends: string|null, endless: bool, state: key-of<self::STATES>, isLive: bool, shares: int, people: int, offers: int}>, list<array{home: int, round: int|null, address: string, launch: string|null, ends: string|null, endless: bool, state: key-of<self::STATES>, isLive: bool, shares: int, people: int, offers: int}>, array<string, mixed>}
     */
    private function read(User $user, Request $request): array
    {
        $filters = [...['state' => null, 'sort' => 'newest', 'q' => null, 'from' => null, 'to' => null, 'with' => null], ...array_filter($request->validate([
            'state' => ['nullable', Rule::in(array_keys(self::STATES))], 'sort' => ['nullable', Rule::in(self::SORTS)], 'q' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'with' => ['nullable', Rule::in(['shares', 'offers'])],
        ], ['to.after_or_equal' => 'The last day comes before the first day.']))];
        $all = $this->all($user);
        $rows = array_values(array_filter($all, fn (array $one): bool => ($filters['state'] === null || $one['state'] === $filters['state'])
            && ($filters['q'] === null || mb_stripos("{$one['address']} {$one['home']}", trim((string) $filters['q'])) !== false)
            && ($filters['with'] === null || $one[$filters['with']] > 0)
            && ($filters['from'] === null || ($one['launch'] ?? '') >= $filters['from'])
            && ($filters['to'] === null || ($one['launch'] !== null && $one['launch'] <= $filters['to']))));
        // A home without a campaign has no day, so it comes after the others.
        usort($rows, fn (array $a, array $b): int => match ($filters['sort']) {
            'oldest' => [$a['launch'] ?? '9', $a['home']] <=> [$b['launch'] ?? '9', $b['home']],
            'ending' => [$a['state'] !== 'active', $a['ends'] ?? '9'] <=> [$b['state'] !== 'active', $b['ends'] ?? '9'],
            'shares' => $b['shares'] <=> $a['shares'],
            'offers' => $b['offers'] <=> $a['offers'],
            default => [$b['launch'] ?? '', $b['home']] <=> [$a['launch'] ?? '', $a['home']],
        });

        return [$all, $rows, $filters];
    }

    /** @return list<array{home: int, round: int|null, address: string, launch: string|null, ends: string|null, endless: bool, state: key-of<self::STATES>, isLive: bool, shares: int, people: int, offers: int}> */
    private function all(User $user): array
    {
        $sales = $this->homes->sales($user, $this->current->get());
        $rounds = Round::query()->with('offers')->where(fn (Builder $any) => $any->whereIn('listing_id', array_keys($sales))->orWhere('opened_by', $user->id)->orWhereJsonContains('helpers', $user->id))->latest('id')->limit(500)->get()->unique('listing_id')->keyBy('listing_id');
        $ids = array_values(array_unique([...array_keys($sales), ...$rounds->keys()->map(fn (mixed $id): int => (int) $id)->all()]));
        $shares = $this->trail->ofHomes($ids);
        $rows = [];

        foreach ($ids as $id) {
            $round = $rounds->get($id);
            $brought = $shares[$id] ?? ['links' => 0, 'people' => 0];

            if ($round === null && $brought['links'] === 0) {
                continue;
            }

            $stage = $round?->stage();
            $rows[] = [
                'home' => $id, 'round' => $round?->id, 'address' => $sales[$id] ?? $this->homes->home($id)->fullAddress ?? 'A home',
                'launch' => $round === null ? null : $this->day($round->starts_at ?? $round->created_at), 'ends' => $round === null || $round->isEndless() ? null : $this->day($round->ends_at), 'endless' => $round?->isEndless() ?? false,
                'state' => match ($stage) {
                    null => 'shared', 'soon' => 'soon', 'takes', 'choosing', 'agreed' => 'active', default => 'ended'
                },
                'isLive' => isset($sales[$id]) && $this->stages->stage($id) === 'active', 'shares' => $brought['links'], 'people' => $brought['people'],
                'offers' => $round?->offers->filter(fn (Offer $one): bool => $one->status !== 'back')->count() ?? 0,
            ];
        }

        return $rows;
    }
}
