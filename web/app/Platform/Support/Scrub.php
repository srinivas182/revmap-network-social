<?php

declare(strict_types=1);

namespace App\Platform\Support;

/** Takes personal details, keys and addresses with a secret in them out of a text, before it is kept in a log or leaves SRE. */
final class Scrub
{
    /** @param  list<string>  $names  people whose name must not be in it either */
    public static function clean(string $text, array $names = []): string
    {
        $text = mb_scrub($text);

        foreach ([
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[email]',
            // What the database says about a value: Key (email)=(jo@example.test)
            '/\)=\([^)]*\)/' => ')=([value])',
            '/\b(bearer|token|key|secret|password|code|signature)(["\']?\s*[=:]\s*["\']?)(?=\S*\d)[^\s"\'&,;]+/i' => '$1$2[secret]',
            '/\b(bearer|password)\s+(is\s+)?[^\s,;]{6,}/i' => '$1 [secret]',
            '/\b(?:sk|pk|rk|whsec|xkeysib|ghp|gho|eyJ)[-_A-Za-z0-9.]{12,}/' => '[secret]',
            // Letters and numbers in one long row are a key or a private link.
            '/(?<![A-Za-z0-9])(?=[A-Za-z0-9_\-]*\d)(?=[A-Za-z0-9_\-]*[A-Za-z])[A-Za-z0-9]{20,}(?![A-Za-z0-9])/' => '[secret]',
            '/\b(?:\d{1,3}\.){3}\d{1,3}\b/' => '[address]',
            '/\b(?:[0-9a-f]{1,4}:){4,}[0-9a-f:]*/i' => '[address]',
            // Phones, cards, bank accounts and ABNs.
            '/(?<![\w.])\+?\(?\d(?:[\s()\-]?\d){7,18}(?![\w])/' => '[number]',
        ] as $find => $put) {
            $text = (string) preg_replace($find, $put, $text);
        }

        foreach ($names as $name) {
            $parts = array_filter(preg_split('/\s+/', trim($name)) ?: [], fn (string $one): bool => mb_strlen($one) > 1);

            foreach ([trim($name), ...$parts] as $one) {
                $one === '' || $text = (string) preg_replace('/(?<!\pL)'.preg_quote($one, '/').'(?!\pL)/iu', '[name]', $text);
            }
        }

        return $text;
    }

    /** Only the page. What stands after the question mark can say who someone is. */
    public static function page(?string $address): ?string
    {
        $path = $address === null ? null : parse_url($address, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? mb_substr(self::clean($path), 0, 250) : null;
    }
}
