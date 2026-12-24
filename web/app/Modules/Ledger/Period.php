<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use Carbon\CarbonImmutable;
use LogicException;

/** One month such as 2027-03, or one tax year such as 2027, which runs from July 2026 to June 2027. */
final readonly class Period
{
    public const ZONE = 'Australia/Melbourne';

    private function __construct(public string $key, public string $label, public CarbonImmutable $from, public CarbonImmutable $to) {}

    public static function read(string $key): ?self
    {
        if (preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $key) === 1) {
            $from = CarbonImmutable::parse("{$key}-01", self::ZONE);

            return new self($key, $from->format('F Y'), $from, $from->addMonth());
        }

        if (preg_match('/^20\d\d$/', $key) === 1) {
            $from = CarbonImmutable::parse(((int) $key - 1).'-07-01', self::ZONE);

            return new self($key, 'Tax year '.($from->year).' to '.$key, $from, $from->addYear());
        }

        return null;
    }

    public static function month(?CarbonImmutable $at = null): self
    {
        return self::read(($at ?? CarbonImmutable::now())->setTimezone(self::ZONE)->format('Y-m')) ?? throw new LogicException('A month always exists.');
    }

    public static function year(?CarbonImmutable $at = null): self
    {
        $at = ($at ?? CarbonImmutable::now())->setTimezone(self::ZONE);

        return self::read((string) ($at->month >= 7 ? $at->year + 1 : $at->year)) ?? throw new LogicException('A year always exists.');
    }

    public function isOver(): bool
    {
        return $this->to->isPast();
    }
}
