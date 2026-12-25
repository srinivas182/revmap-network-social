<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeNews;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Moments\Contracts\SoldAddress;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\Post;

/** Homes with a reason to share them today, near what this member likes. */
final readonly class Today
{
    public const TAGS = ['new' => 'New today', 'open' => 'Open this Saturday', 'price' => 'New price', 'auction' => 'Auction today', 'sold' => 'Just sold', 'let' => 'Just leased'];

    private const TUNES = ['new' => 'bright', 'open' => 'bright', 'auction' => 'proud', 'sold' => 'proud', 'let' => 'proud'];

    public function __construct(private HomeNews $news, private HomeLists $lists, private SoldAddress $sold) {}

    /**
     * @param  list<int>  $like  homes this member shared or saved
     * @return list<array{kind: string, tag: string, words: string, home: array<string, mixed>}>
     */
    public function for(User $user, array $like, int $most = 6): array
    {
        $all = $this->news->today(40);
        $homes = [];

        foreach ($this->lists->some([...array_column($all, 'home'), ...$like]) as $card) {
            $homes[(int) $card['id']] = $card;
        }

        $near = array_count_values(array_filter(array_map(fn (int $id): ?string => $homes[$id]['suburb'] ?? null, $like)));
        $mine = array_flip(array_map(fn (array $card): int => (int) $card['id'], $this->lists->of('agent', $user->id, ['buy', 'rent', 'sold'], 60)));
        $lanes = [];

        foreach ($all as $at => $one) {
            $card = $homes[$one['home']] ?? null;

            if ($card !== null && $card['photos'] !== []) {
                // Their own homes first, then the suburbs they share most, then the order of the news.
                $lanes[$one['kind']][] = [[isset($mine[$one['home']]) ? 0 : 1, -($near[$card['suburb']] ?? 0), $at], $one, $card];
            }
        }

        foreach ($lanes as &$lane) {
            usort($lane, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        }

        unset($lane);
        $picked = [];
        $used = [];

        // One of each kind, then a second one. A home comes once.
        for ($turn = 0; $turn < 12 && count($picked) < $most; $turn++) {
            foreach ($lanes as $kind => $lane) {
                if (! isset($lane[$turn]) || count($picked) >= $most) {
                    continue;
                }

                [, $one, $card] = $lane[$turn];
                $words = isset($used[$one['home']]) ? null : ($this->news->of($one['home'])[$kind] ?? null);

                if ($words !== null) {
                    $used[$one['home']] = true;
                    $picked[] = ['kind' => $kind, 'tag' => self::TAGS[$kind], 'words' => $words, 'home' => $card];
                }
            }
        }

        return $picked;
    }

    /** A home that is sold or leased belongs to somebody now. Its street is on a post only after a yes from the seller. */
    public function address(PublicHome $home): string
    {
        return in_array($home->market, ['sold', 'let'], true) && $this->sold->mayAddress($home->id) !== true ? "{$home->suburb} {$home->state}" : (string) $home->card['address'];
    }

    /** @return array{Post, string|null} the post, and the words of today; both plain when the reason is not true any more */
    public function post(PublicHome $home, ?string $kind, bool $isAd): array
    {
        $words = $kind === null ? null : ($this->news->of($home->id)[$kind] ?? null);
        $kind = $words === null ? null : $kind;
        $card = $home->card;
        $rooms = implode(', ', array_filter([$home->beds ? "{$home->beds} bed" : null, $home->baths ? "{$home->baths} bath" : null, $home->cars ? "{$home->cars} car" : null]));
        $lines = array_values(array_filter([$rooms === '' ? null : $rooms, in_array($kind, ['open', 'auction'], true) ? $words : null]));

        return [new Post(array_values($card['photos']), (string) $card['price'], $this->address($home), $lines, $kind === null ? null : self::TAGS[$kind], $isAd, self::TUNES[$kind ?? ''] ?? 'warm'), $words];
    }
}
