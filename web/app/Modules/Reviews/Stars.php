<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Modules\Reviews\Contracts\AgentStars;
use App\Platform\Features\Features;

final readonly class Stars implements AgentStars
{
    public function __construct(private Features $features, private Proofs $proofs) {}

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

        return [...$this->numbers($agentId), 'reviews' => $this->some($agentId, 0), 'write' => $mine === null ? null : ['token' => $mine->token, 'how' => $mine->how->label(), 'done' => $mine->review !== null], 'mayComplain' => $visitor !== null];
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
