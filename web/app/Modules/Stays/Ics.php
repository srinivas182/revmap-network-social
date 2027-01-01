<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;

/** Reads and writes the calendar files that booking sites use (iCalendar). We take the days and nothing else: no names and no notes. */
final class Ics
{
    private const MOST = 3000;

    /**
     * @return list<array{string, string}> first night and day of leaving
     */
    public static function read(string $file): array
    {
        if (! str_contains(substr($file, 0, 2000), 'BEGIN:VCALENDAR')) {
            throw new InvalidArgumentException('This is not a calendar.');
        }

        // A long line goes on in the next one, which then starts with a space.
        $lines = preg_split('/\r\n|\r|\n/', (string) preg_replace('/(\r\n|\r|\n)[ \t]/', '', $file)) ?: [];
        $spans = [];
        $event = null;

        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $event = [];
            } elseif ($line === 'END:VEVENT') {
                $span = $event === null ? null : self::span($event);
                $span === null || $spans[] = $span;
                $event = null;

                if (count($spans) > self::MOST) {
                    throw new InvalidArgumentException('This calendar is too long.');
                }
            } elseif ($event !== null && preg_match('/^(DTSTART|DTEND|STATUS|TRANSP)((?:;[^:]*)?):(.+)$/', $line, $found) === 1) {
                $event[$found[1]] = trim($found[3]);
            }
        }

        return $spans;
    }

    /** @param list<array{key: string, starts: CarbonImmutable, ends: CarbonImmutable}> $blocks */
    public static function write(array $blocks, string $title = 'Not available'): string
    {
        $title = addcslashes((string) preg_replace('/\s+/', ' ', $title), ',;\\');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Social Real Estate//Stays//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];

        foreach ($blocks as $one) {
            array_push($lines, 'BEGIN:VEVENT', "UID:{$one['key']}@socialrealestate.ai", 'DTSTAMP:'.now('UTC')->format('Ymd\THis\Z'), 'DTSTART;VALUE=DATE:'.$one['starts']->format('Ymd'), 'DTEND;VALUE=DATE:'.$one['ends']->format('Ymd'), "SUMMARY:{$title}", 'END:VEVENT');
        }

        return implode("\r\n", [...$lines, 'END:VCALENDAR'])."\r\n";
    }

    /**
     * @param  array<string, string>  $event
     * @return array{string, string}|null
     */
    private static function span(array $event): ?array
    {
        $starts = self::day($event['DTSTART'] ?? '');

        // "Free" in a calendar means that it does not take the day.
        if ($starts === null || ($event['STATUS'] ?? '') === 'CANCELLED' || ($event['TRANSP'] ?? '') === 'TRANSPARENT') {
            return null;
        }

        $ends = self::day($event['DTEND'] ?? '') ?? $starts;
        $ends = $ends > $starts ? $ends : CarbonImmutable::parse($starts, 'UTC')->addDay()->toDateString();

        return $ends < now()->subDay()->toDateString() || $starts > now()->addYears(3)->toDateString() ? null : [$starts, $ends];
    }

    private static function day(string $value): ?string
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})(?:T(\d{6})(Z?))?$/', $value, $found) !== 1 || ! checkdate((int) $found[2], (int) $found[3], (int) $found[1])) {
            return null;
        }

        if (($found[5] ?? '') !== 'Z') {
            return "{$found[1]}-{$found[2]}-{$found[3]}";
        }

        try {
            return CarbonImmutable::createFromFormat('Ymd\THis\Z', $value, 'UTC')?->setTimezone('Australia/Sydney')->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}
