<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** What Facebook, WhatsApp, LinkedIn and X show for a link that somebody shares: the picture, the headline and the words of that post. */
final readonly class LinkCard
{
    public function __construct(private Links $links, private Today $today, private PublicHomes $homes) {}

    /** @return array{title: string, words: string, picture: string, path: string}|null null when the page itself says it best */
    public function of(int $userId, ?string $group, string $path, ?string $card): ?array
    {
        $user = User::query()->find($userId);
        // Whoever may earn says so, also in the card.
        $ad = $user === null ? null : $this->links->ad($user, $group, $path);
        $isAd = $ad !== null;
        $say = fn (string $title, string $words, string $picture): array => ['title' => ($isAd ? 'Ad · ' : '').$title, 'words' => Str::limit(($group !== null && $isAd ? "{$ad}. " : '').(string) preg_replace('/\s+/', ' ', $words), 280), 'picture' => $picture, 'path' => $path];

        if (preg_match('#^/property/(?:.+-)?(\d+)$#', $path, $found) === 1) {
            $home = $this->homes->find((int) $found[1]);

            if ($home === null) {
                return null;
            }

            [$post, $why] = $this->today->post($home, $card, $isAd);

            return $say("{$post->title}, {$post->about}", implode('. ', array_filter([$why, $post->lines[0] ?? null, $home->card['headline'] ?? null])).'.', URL::signedRoute('share.picture', array_filter(['id' => $found[1], 'shape' => 'wide', 'why' => $why === null ? null : $card, 'ad' => $isAd ? 1 : null])));
        }

        $post = $card === null ? null : Invites::find($card);

        return $post === null || $path !== "/for/{$post['who']}" ? null : $say($post['title'], $post['hook'], Invites::picture($post['key'], 'wide', $isAd));
    }
}
