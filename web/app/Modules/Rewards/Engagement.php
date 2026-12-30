<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Pulse\Contracts\HomeTotals;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Who brought people to one home, step by step, with the same points that divide the bonus.
 *
 * @phpstan-type Step array{step: string, at: string, days: int, points: float, factor: float, score: float}
 * @phpstan-type Row array{code: string, name: string|null, place: int, score: float, share: float, in: bool, cents: int, people: int, steps: list<Step>}
 */
final readonly class Engagement
{
    private const WORDS = ['opened' => 'Opened the shared link', 'asked' => 'Asked the agent', 'booked' => 'Booked an inspection', 'came' => 'Came to the inspection', 'offered' => 'Made an offer', 'contract' => 'Asked for the contract', 'bought' => 'Bought the home'];

    public function __construct(private ShareTrail $trail, private AgencyDirectory $directory, private Engine $engine, private HomeTotals $totals, private HomeViews $views) {}

    /** @return array{rows: list<Row>, activities: list<array{no: int, group: string, words: string, tier: int, points: float, paid: bool, times: int|null}>, bonus: int, top: int, least: float, fades: int, ended: string|null} */
    public function of(int $home, ?int $agencyId, bool $withNames): array
    {
        $rule = RewardRule::query()->where(['kind' => 'listing', 'part' => 'social', 'status' => 'live'])->latest('id')->first();
        $terms = $rule?->read() ?? Terms::from(['shares' => ['sre' => 2000, 'sharer' => 8000], 'credit' => 'top', 'points' => Terms::TOP_POINTS]);
        $over = DB::table('reward_homes')->where('listing_id', $home)->value('ended_at');
        $at = $over === null ? CarbonImmutable::now() : CarbonImmutable::parse($over);
        $not = $terms->agency || $agencyId === null ? [] : array_keys($this->directory->everyone($agencyId));
        $brought = $this->trail->forHome($home);
        $found = Credit::divide($terms, $brought, $not, $at);
        $steps = [];
        $count = array_fill_keys(array_keys(self::WORDS), 0);

        foreach ($brought as $one) {
            $all = $one->steps === [] ? [$one->step => $one->at] : $one->steps;
            $who = array_values(array_filter($one->shares, fn (array $share): bool => ! in_array($share['user'], $not, true)))[0]['user'] ?? null;
            $count['opened'] += isset($all['opened']) ? 0 : 1;

            foreach ($all as $step => $when) {
                $count[$step]++;

                if ($who !== null) {
                    $days = (int) max(0, floor($when->diffInDays($at)));
                    $factor = $terms->fades === 0 ? 1.0 : max(0.0, 1 - max(0, $when->diffInDays($at)) / $terms->fades);
                    $points = (float) ($terms->points[$step] ?? 0);
                    $steps[$who][] = ['step' => self::WORDS[$step] ?? $step, 'at' => $when->toIso8601String(), 'days' => $days, 'points' => $points, 'factor' => round($factor, 3), 'score' => round($points * $factor, 2)];
                    $people[$who][$one->person] = true;
                }
            }
        }

        $scores = array_map(fn (array $some): float => array_sum(array_column($some, 'score')), $steps);
        arsort($scores);
        $sum = array_sum($scores);
        $bonus = $this->engine->bonusNow($home);
        $parts = $found === [] ? [] : Cents::divide($bonus, array_map(fn (array $one): int => $one['weight'], $found));

        // After the end it is no longer a guess: the parts that people really have.
        if ($over !== null) {
            $had = Reward::query()->where('who', Who::Sharer)->whereNotNull('user_id')->where('status', '<>', 'cancelled')->whereIn('source_id', Source::query()->select('id')->where(['kind' => 'listing', 'subject_id' => $home]))->selectRaw('user_id, sum(amount - back) as cents')->groupBy('user_id')->pluck('cents', 'user_id');
            $parts = $had->isEmpty() ? $parts : $had->map(fn (mixed $one): int => (int) $one)->all();
            $bonus = array_sum($parts);
        }

        $users = User::query()->whereKey(array_keys($scores))->get(['id', 'name', 'share_code'])->keyBy('id');
        $rows = [];
        $place = 0;

        foreach (array_slice($scores, 0, 20, true) as $id => $score) {
            $place++;
            $some = $steps[$id];
            usort($some, fn (array $a, array $b): int => $b['score'] <=> $a['score']);
            $rows[] = ['code' => (string) ($users[$id]->share_code ?? 'Closed'), 'name' => $withNames ? ($users[$id]->name ?? 'A closed account') : null, 'place' => $place, 'score' => round($score, 2), 'share' => $sum > 0 ? round($score / $sum * 100, 1) : 0.0, 'in' => isset($found[$id]), 'cents' => $parts[$id] ?? 0, 'people' => count($people[$id] ?? []), 'steps' => array_slice($some, 0, 60)];
        }

        return ['rows' => $rows, 'activities' => $this->activities($home, $count, $terms), 'bonus' => $bonus, 'top' => $terms->top, 'least' => $terms->least / 100, 'fades' => $terms->fades, 'ended' => $over === null ? null : $at->toIso8601String()];
    }

    /**
     * @param  array<string, int>  $count
     * @return list<array{no: int, group: string, words: string, tier: int, points: float, paid: bool, times: int|null}>
     */
    private function activities(int $home, array $count, Terms $terms): array
    {
        $did = $this->totals->of($home);
        $seen = $this->views->between($home, CarbonImmutable::now()->subYears(5), CarbonImmutable::now());
        $shares = DB::table('home_pulses')->where(['listing_id' => $home, 'kind' => 'share'])->selectRaw("coalesce(sum(times) filter (where way in ('facebook', 'linkedin', 'pinterest', 'x')), 0) as social, coalesce(sum(times) filter (where way = 'member'), 0) as member, coalesce(sum(times), 0) as every")->firstOrFail();
        $times = [
            ...$count, 'social' => (int) $shares->social, 'member' => (int) $shares->member, 'link' => (int) $shares->every - (int) $shares->social - (int) $shares->member,
            'people' => $seen['people'], 'again' => max(0, $seen['views'] - $seen['people']), 'photos' => ($did['photos'] ?? 0) + ($did['allphotos'] ?? 0), 'plan' => ($did['plan'] ?? 0) + ($did['video'] ?? 0) + ($did['tour'] ?? 0), 'save' => $did['save'] ?? 0, 'cost' => $did['cost'] ?? 0, 'call' => $did['call'] ?? 0,
        ];

        return array_values(array_map(fn (array $one): array => [
            'no' => $one[0], 'group' => $one[1], 'words' => $one[2], 'tier' => $one[3], 'points' => (float) (in_array($one[6], Activities::PAID, true) ? ($terms->points[$one[6]] ?? $one[4]) : $one[4]), 'paid' => $one[5], 'times' => $one[6] === null ? null : ($times[$one[6]] ?? 0),
        ], Activities::ALL));
    }
}
