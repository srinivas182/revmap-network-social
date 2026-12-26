<?php

declare(strict_types=1);

namespace App\Modules\Meet;

/** People are sent to a room only at a service that we know. */
final class VideoLink
{
    public const HOMES = ['meet.google.com', 'zoom.us', 'zoom.com', 'teams.microsoft.com', 'teams.live.com', 'whereby.com', 'webex.com'];

    /** @param list<string> $homes */
    public static function isAt(string $link, array $homes = self::HOMES): bool
    {
        $parts = parse_url($link);

        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port']) || strlen($parts['path'] ?? '') < 4) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return array_any($homes, fn (string $home): bool => $host === $home || str_ends_with($host, ".{$home}"));
    }
}
