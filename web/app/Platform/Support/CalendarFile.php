<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Carbon\CarbonImmutable;

/** Files that Google, Outlook and Apple calendars all read. */
final class CalendarFile
{
    /** @param list<string> $events */
    public static function file(string $method, array $events, ?string $name = null): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Social Real Estate//EN', 'CALSCALE:GREGORIAN', "METHOD:{$method}"];
        $name === null || array_push($lines, 'X-WR-CALNAME:'.self::plain($name), 'REFRESH-INTERVAL;VALUE=DURATION:PT15M', 'X-PUBLISHED-TTL:PT15M');

        return implode("\r\n", [...$lines, ...$events, 'END:VCALENDAR'])."\r\n";
    }

    /** @param list<string> $more */
    public static function event(string $id, CarbonImmutable $start, CarbonImmutable $end, string $title, string $place, string $words, int $sequence = 0, string $status = 'CONFIRMED', array $more = []): string
    {
        $at = fn (CarbonImmutable $time): string => $time->utc()->format('Ymd\THis\Z');

        return implode("\r\n", array_map(self::fold(...), ['BEGIN:VEVENT', "UID:{$id}@socialrealestate.ai", 'DTSTAMP:'.$at(CarbonImmutable::now()), 'DTSTART:'.$at($start), 'DTEND:'.$at($end), "SEQUENCE:{$sequence}", "STATUS:{$status}", 'SUMMARY:'.self::plain($title), 'LOCATION:'.self::plain($place), 'DESCRIPTION:'.self::plain($words), ...$more, 'END:VEVENT']));
    }

    /** Typed words can never start a new line of the file. */
    private static function plain(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $text);
    }

    /** The standard allows 75 bytes in a line. */
    private static function fold(string $line): string
    {
        $parts = [];

        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73);
            $parts[] = $part;
            $line = substr($line, strlen($part));
        }

        return implode("\r\n ", [...$parts, $line]);
    }
}
