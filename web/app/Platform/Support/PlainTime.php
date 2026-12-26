<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Carbon\CarbonImmutable;

/** Reads "Call Mia tomorrow 3pm, urgent" as a title, a day, a time and a mark. Plain rules, so it is free, at once, and the same every time. */
final class PlainTime
{
    private const DAYS = ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 7];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    /** @return array{title: string, due_on: string|null, due_at: string|null, is_urgent: bool, repeats: string|null} */
    public static function read(string $words, CarbonImmutable $today): array
    {
        $left = ' '.trim((string) preg_replace('/\s+/', ' ', $words)).' ';
        $day = $time = $repeats = null;
        $take = function (string $pattern) use (&$left): ?array {
            if (preg_match($pattern, $left, $part) !== 1) {
                return null;
            }

            $left = (string) preg_replace($pattern, ' ', $left, 1);

            return $part;
        };
        $isUrgent = $take('/[ ,]+(urgent|asap|important)[ !.,]+/i') !== null;

        if (($part = $take('/[ ,]+(?:every (day|week|month)|(daily|weekly|monthly)(?=[ ,.]*$))(?=[ ,.])/i')) !== null) {
            $repeats = ['day' => 'day', 'week' => 'week', 'month' => 'month', 'daily' => 'day', 'weekly' => 'week', 'monthly' => 'month'][strtolower($part[1] !== '' ? $part[1] : $part[2])];
        } elseif (($part = $take('/[ ,]+every ('.implode('|', array_keys(self::DAYS)).')(?=[ ,.])/i')) !== null) {
            $repeats = 'week';
            $day = self::next($today, self::DAYS[strtolower($part[1])]);
        }

        // A time needs a sign that it is one: "at", a colon, am or pm. "3 bed" is not a time.
        if (($part = $take('/[ ,]+(?:at )?(\d{1,2})(?:[:.](\d{2}))? ?(am|pm)(?=[ ,.])/i')) !== null) {
            $hour = (int) $part[1] % 12 + (strtolower($part[3]) === 'pm' ? 12 : 0);
            $time = (int) $part[1] >= 1 && (int) $part[1] <= 12 && (int) $part[2] < 60 ? sprintf('%02d:%02d', $hour, (int) $part[2]) : null;
        } elseif (($part = $take('/[ ,]+(?:at )(\d{1,2})[:.](\d{2})(?=[ ,.])/i')) !== null) {
            $time = (int) $part[1] < 24 && (int) $part[2] < 60 ? sprintf('%02d:%02d', (int) $part[1], (int) $part[2]) : null;
        }

        if ($day === null) {
            $day = match (true) {
                $take('/[ ,]+(?:by |on )?(?:today|tonight)(?=[ ,.])/i') !== null => $today,
                $take('/[ ,]+(?:by )?(?:tomorrow|tmrw)(?=[ ,.])/i') !== null => $today->addDay(),
                $take('/[ ,]+(?:by )?next week(?=[ ,.])/i') !== null => $today->addWeek()->startOfWeek(),
                ($part = $take('/[ ,]+in (\d{1,2}) (day|week|month)s?(?=[ ,.])/i')) !== null => match (strtolower($part[2])) {
                    'day' => $today->addDays((int) $part[1]), 'week' => $today->addWeeks((int) $part[1]), default => $today->addMonthsNoOverflow((int) $part[1]),
                },
                // "sun" and "sat" can be words of their own, as in "the sun room", so they need a small word before them.
                ($part = $take('/[ ,]+(?:by |on |next |this )(sat|sun)(?=[ ,.])/i')) !== null => self::next($today, self::dayOf($part[1])),
                ($part = $take('/[ ,]+(?:by |on |next |this )?(monday|tuesday|wednesday|thursday|friday|saturday|sunday|mon|tues?|wed|thu(?:rs)?|fri)(?=[ ,.])/i')) !== null => self::next($today, self::dayOf($part[1])),
                ($part = $take('#[ ,]+(?:by |on )?(\d{1,2})/(\d{1,2})(?:/(\d{2,4}))?(?=[ ,.])#')) !== null => self::date((int) $part[1], (int) $part[2], isset($part[3]) ? (int) $part[3] : null, $today),
                ($part = $take('/[ ,]+(?:by |on )?(\d{1,2})(?:st|nd|rd|th)? ('.implode('|', array_keys(self::MONTHS)).')[a-z]*(?=[ ,.])/i')) !== null => self::date((int) $part[1], self::MONTHS[strtolower($part[2])], null, $today),
                default => null,
            };
        }

        $title = trim((string) preg_replace(['/\s+/', '/ (?=[,.;])/'], [' ', ''], $left), ' ,.;-');

        return ['title' => mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1), 'due_on' => ($day ?? ($time !== null || $repeats !== null ? $today : null))?->toDateString(), 'due_at' => $time, 'is_urgent' => $isUrgent, 'repeats' => $repeats];
    }

    private static function dayOf(string $short): int
    {
        foreach (self::DAYS as $day => $number) {
            if (str_starts_with($day, strtolower(substr($short, 0, 3)))) {
                return $number;
            }
        }

        return 1;
    }

    /** The next such day, never today: whoever means today says so. */
    private static function next(CarbonImmutable $today, int $day): CarbonImmutable
    {
        return $today->addDays((($day - $today->dayOfWeekIso + 6) % 7) + 1);
    }

    private static function date(int $day, int $month, ?int $year, CarbonImmutable $today): ?CarbonImmutable
    {
        $year = $year === null ? $today->year : ($year < 100 ? 2000 + $year : $year);

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        $date = CarbonImmutable::create($year, $month, $day);

        return $date !== null && $date->lt($today) && $date->diffInDays($today) > 60 ? $date->addYear() : $date;
    }
}
