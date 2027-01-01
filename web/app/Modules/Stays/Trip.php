<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The days somebody wants to stay, as the address of a page says them. Wrong days are no days. */
final readonly class Trip
{
    public const MOST_NIGHTS = 90;

    private function __construct(public ?CarbonImmutable $arrive, public ?CarbonImmutable $leave, public int $guests) {}

    public static function from(Request $request): self
    {
        return self::of($request->query('arrive'), $request->query('leave'), $request->query('guests'));
    }

    public static function of(mixed $arrive, mixed $leave, mixed $guests): self
    {
        $arrive = self::day($arrive);
        $leave = self::day($leave);
        $isGood = $arrive !== null && $leave !== null && $leave->greaterThan($arrive) && $arrive->greaterThanOrEqualTo(now('Australia/Perth')->startOfDay()->subDay()->toDateString()) && $arrive->diffInDays($leave) <= self::MOST_NIGHTS && $arrive->lessThan(now()->addYears(2));

        return new self($isGood ? $arrive : null, $isGood ? $leave : null, is_scalar($guests) && ctype_digit((string) $guests) ? max(1, min(50, (int) $guests)) : 2);
    }

    public function nights(): int
    {
        return $this->arrive === null || $this->leave === null ? 0 : (int) $this->arrive->diffInDays($this->leave);
    }

    /** @return array{arrive: string|null, leave: string|null, guests: int, nights: int} */
    public function view(): array
    {
        return ['arrive' => $this->arrive?->toDateString(), 'leave' => $this->leave?->toDateString(), 'guests' => $this->guests, 'nights' => $this->nights()];
    }

    private static function day(mixed $typed): ?CarbonImmutable
    {
        if (! is_string($typed) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $typed, $found) !== 1 || ! checkdate((int) $found[2], (int) $found[3], (int) $found[1])) {
            return null;
        }

        return CarbonImmutable::parse($typed, 'UTC');
    }
}
