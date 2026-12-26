<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

/**
 * The address that opens a place with everything it takes from a website. Facebook takes only a link,
 * so the picture and the words travel in the card of that link. That is their own rule.
 */
final class Networks
{
    public const ALL = ['facebook', 'whatsapp', 'linkedin', 'x'];

    /** The link says where it went and which post it was, so the card shows that post. */
    public static function link(string $link, string $place, ?string $card): string
    {
        return $link.'?'.http_build_query(array_filter(['p' => (string) array_search($place, Results::LETTERS, true), 'c' => $card]));
    }

    /** @param  array<string, string>  $posts  from ReadyPost */
    public static function address(string $place, string $link, array $posts): string
    {
        $whole = rawurlencode(str_replace('{link}', $link, $posts[$place] ?? '{link}'));

        return match ($place) {
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($link),
            'whatsapp' => "https://wa.me/?text={$whole}",
            'linkedin' => "https://www.linkedin.com/feed/?shareActive=true&text={$whole}",
            default => "https://twitter.com/intent/tweet?text={$whole}",
        };
    }
}
