<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Platform\Features\Features;

final readonly class Stars implements AgentStars
{
    public function __construct(private Features $features, private Proofs $proofs, private LeadFacts $leads) {}

    public function of(array $agents): array
    {
        if ($agents === [] || ! $this->features->enabled('module.reviews', auth()->user())) {
            return [];
        }

        $found = [];

        foreach (Review::query()->live()->toBase()->whereIn('agent_id', $agents)->selectRaw('agent_id, avg(stars) as average, count(*) as total')->groupBy('agent_id')->get() as $one) {
            $found[(int) $one->agent_id] = ['average' => round((float) $one->average, 1), 'count' => (int) $one->total];
        }

        return $found;
    }

    public function page(int $agentId, ?User $visitor): ?array
    {
        if (! $this->features->enabled('module.reviews', $visitor)) {
            return null;
        }

        $mine = $visitor === null || $visitor->id === $agentId ? null : $this->proofs->between($visitor, $agentId);

        $numbers = $this->numbers($agentId);

        return [...$numbers, 'badges' => $this->badges($agentId, $numbers), 'reviews' => $this->some($agentId, 0), 'write' => $mine === null ? null : ['token' => $mine->token, 'how' => $mine->how->label(), 'done' => $mine->review !== null], 'mayComplain' => $visitor !== null];
    }

    /**
     * Each badge follows from a number, comes and goes by itself, and nobody can buy one.
     *
     * @param  array{average: float|null, count: int}  $numbers
     * @return list<array{key: string, label: string, why: string}>
     */
    public function badges(int $agentId, array $numbers): array
    {
        $minutes = $this->leads->answers($agentId);
        $all = Review::query()->live()->where('agent_id', $agentId)->where('created_at', '<', now()->subDays(3));
        $answered = $numbers['count'] < 5 ? 0 : (clone $all)->whereNotNull('reply')->count() / max(1, $all->count());

        return array_values(array_filter([
            ['key' => 'licence', 'label' => 'Licence checked', 'why' => 'A person at SRE checked the licence, and we look again before it ends.'],
            $minutes !== null && $minutes <= 240 ? ['key' => 'fast', 'label' => $minutes < 60 ? 'Answers within an hour' : 'Answers within '.(int) ceil($minutes / 60).' hours', 'why' => 'The middle time to a first answer over the last 90 days.'] : null,
            $numbers['count'] >= 5 && $numbers['average'] >= 4.5 ? ['key' => 'loved', 'label' => 'Top rated', 'why' => '4.5 stars or more, from five people or more.'] : null,
            $answered >= 0.8 ? ['key' => 'listens', 'label' => 'Answers reviews', 'why' => 'Answers 8 of 10 reviews or more, also the hard ones.'] : null,
        ]));
    }

    /** @return array{average: float|null, count: int, spread: array<int, int>, good: list<array{label: string, total: int}>, again: int|null} */
    public function numbers(int $agentId): array
    {
        $all = Review::query()->live()->where('agent_id', $agentId);
        $spread = (clone $all)->toBase()->selectRaw('stars, count(*) as total')->groupBy('stars')->pluck('total', 'stars');
        $count = (int) $spread->sum();
        $asked = (clone $all)->whereNotNull('again')->count();
        $good = [];

        foreach (Review::GOOD as $key => $label) {
            $total = (clone $all)->whereJsonContains('good', $key)->count();
            $total === 0 || $good[] = ['label' => $label, 'total' => $total];
        }

        usort($good, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return [
            'average' => $count === 0 ? null : round($spread->map(fn (mixed $total, int $stars): int => $stars * (int) $total)->sum() / $count, 1), 'count' => $count,
            'spread' => array_map(fn (int $stars): int => (int) ($spread[$stars] ?? 0), [5 => 5, 4 => 4, 3 => 3, 2 => 2, 1 => 1]),
            'good' => $good, 'again' => $asked === 0 ? null : (int) round((clone $all)->where('again', true)->count() / $asked * 100),
        ];
    }

    /** @return array{list: list<array<string, mixed>>, more: bool} the newest first, whatever the stars */
    public function some(int $agentId, int $skip, int $most = 6): array
    {
        $rows = Review::query()->live()->where('agent_id', $agentId)->orderByDesc('id')->offset($skip)->limit($most + 1)->get();

        return ['list' => array_values($rows->take($most)->map(fn (Review $one): array => $one->card())->all()), 'more' => $rows->count() > $most];
    }
}
