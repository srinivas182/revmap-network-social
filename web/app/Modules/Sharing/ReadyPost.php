<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

/** The same post, written the way each place likes it. {link} is where the link goes. Hashtags only where people use them. */
final class ReadyPost
{
    /**
     * On a wall and in a chat a friend speaks: something to be curious about, and the link. An email has room for the rest.
     *
     * @param  string  $hook  what makes a friend stop
     * @param  list<string>  $points  what the reader gets, each true today
     * @param  list<string>  $tags
     * @return array<string, string> facebook, instagram, linkedin, x, whatsapp, text, email and the subject of the email
     */
    public static function make(string $title, string $hook, string $words, string $ask, array $points, array $tags, ?string $ad, string $name): array
    {
        $tag = fn (int $most): string => implode(' ', array_map(fn (string $one): string => "#{$one}", array_slice($tags, 0, $most)));
        $list = implode("\n", array_map(fn (string $one): string => "• {$one}", $points));
        $join = fn (?string ...$parts): string => implode("\n\n", array_filter($parts, fn (?string $one): bool => $one !== null && trim($one) !== ''));

        return [
            'facebook' => self::say($ad, $join($hook, '👉 {link}', $tag(3))),
            'instagram' => self::say($ad, $join($hook, $ask, $tag(5))),
            'linkedin' => self::say($ad, $join($hook, $ask, '{link}', $tag(3))),
            'x' => self::say($ad, $join($hook, '{link}', $tag(2))),
            'whatsapp' => self::say($ad, $join($hook, '👉 {link}')),
            'text' => self::say($ad, str_replace("\n", ' ', $hook).' {link}'),
            // An email reads as a letter. The mark stands at its end, on a line of its own.
            'email' => $join('Hi,', $hook, $words, $list, "Have a look, it takes two minutes:\n{link}", $ask, "Kind regards,\n{$name}", $ad),
            'subject' => $title,
        ];
    }

    /** A short word goes before the headline, a sentence stands above it. */
    public static function say(?string $ad, string $text): string
    {
        return $ad === null ? $text : (mb_strlen($ad) < 4 ? "{$ad} · {$text}" : "{$ad}\n\n{$text}");
    }
}
