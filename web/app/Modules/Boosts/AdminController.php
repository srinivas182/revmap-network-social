<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Modules\Listings\Contracts\OpenTimes;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class AdminController
{
    public function __construct(private readonly OpenTimes $homes, private readonly Effect $effect) {}

    public function __invoke(): Response
    {
        $address = fn (int $id): string => $this->homes->home($id)->fullAddress ?? 'A home';
        $rows = Boost::query()->orderByRaw('ends_at > now() desc')->orderByDesc('starts_at')->limit(100)->get()->map(fn (Boost $one): array => ['id' => $one->id, 'address' => $address($one->listing_id), 'name' => $one->name, 'kind' => $one->kind, 'live' => $one->isLive(), 'free' => $one->again_of !== null, 'ends' => $one->ends_at->toIso8601String(), 'was' => $one->before['people'], ...$this->effect->of($one)]);
        $judged = $rows->whereIn('verdict', ['more', 'less']);

        return Inertia::render('boosts/admin', [
            'rows' => $rows, 'numbers' => ['boosts' => Boost::live()->where('kind', 'boost')->count(), 'featured' => Boost::live()->where('kind', 'featured')->count(), 'members' => Pass::query()->where('ends_at', '>', now())->count(), 'early' => Phase::query()->where('early_until', '>', now())->count(), 'helped' => $judged->isEmpty() ? null : (int) round($judged->where('verdict', 'more')->count() * 100 / $judged->count()), 'judged' => $judged->count()],
            'busy' => Boost::live()->toBase()->where('kind', 'featured')->selectRaw('postcode, count(*) as total')->groupBy('postcode')->orderByDesc('total')->limit(8)->get()->map(fn (stdClass $one): array => ['label' => (string) $one->postcode, 'value' => (int) $one->total]),
            'early' => Phase::query()->where('early_until', '>', now())->orderBy('early_until')->limit(50)->get()->map(fn (Phase $one): array => ['id' => $one->listing_id, 'address' => $address($one->listing_id), 'opens' => $one->early_until->toIso8601String(), 'guests' => Guest::query()->where('listing_id', $one->listing_id)->count()]),
        ]);
    }
}
