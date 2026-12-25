<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Search\Contracts\HomeMatcher;

/** How a brief looks to the agent and to the client. The client never reads the notes about other clients, or the matches the agent left out. */
final readonly class Show
{
    public function __construct(private HomeLists $lists, private HomeMatcher $matcher, private PlaceFinder $places) {}

    /** @return array<string, mixed> */
    public function brief(Brief $one): array
    {
        $slugs = array_values(array_filter((array) ($one->wish['places'] ?? []), is_string(...)));
        $names = $this->places->named($slugs);

        return ['id' => $one->id, 'name' => $one->name, 'status' => $one->status, 'wish' => (object) $one->wish, 'places' => array_map(fn (string $slug): array => ['slug' => $slug, 'label' => isset($names[$slug]) ? $names[$slug]->label() : $slug], $slugs), 'wishWords' => $this->matcher->words($one->wish), 'words' => $one->words, 'paper' => ['state' => $one->paperState(), 'name' => $one->paper['name'] ?? null, 'until' => $one->paper_until?->toDateString(), 'agreed' => $one->agreed === null ? null : ['name' => $one->agreed['name'], 'at' => $one->agreed['at']]], 'joinedAt' => $one->joined_at?->toIso8601String(), 'at' => $one->created_at->toIso8601String()];
    }

    /** @return list<array<string, mixed>> what the client likes first, then the new ones */
    public function picks(Brief $brief): array
    {
        $picks = $brief->picks()->orderByDesc('id')->get();
        $cards = collect($this->lists->some(array_values($picks->pluck('listing_id')->filter()->map(intval(...))->all())))->keyBy('id');
        $order = ['yes' => 0, '' => 1, 'maybe' => 2, 'no' => 3];

        return array_values($picks->sortBy(fn (Pick $one): int => $order[(string) $one->answer] ?? 1)->map(fn (Pick $one): array => ['id' => $one->id, 'home' => $one->listing_id === null ? null : $cards->get($one->listing_id), 'other' => $one->other, 'gone' => $one->listing_id !== null && ! $cards->has($one->listing_id), 'note' => $one->note, 'answer' => $one->answer, 'reply' => $one->reply, 'answeredAt' => $one->answered_at?->toIso8601String(), 'seen' => $one->seen_at !== null, 'at' => $one->created_at->toIso8601String()])->all());
    }
}
