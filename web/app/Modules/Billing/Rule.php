<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use Carbon\CarbonImmutable;

/** What a product does. A copy is kept with each sale, so a later change never touches it. */
final readonly class Rule
{
    /**
     * @param  int  $first  percent paid at the start
     * @param  int  $days  a package by the day: over how many days. An advert: how long it shows
     * @param  list<string>  $kinds  kinds of property; empty means every kind
     * @param  int  $credits  AI credits that come with it
     * @param  int|null  $spot  an advert's place on the page
     * @param  bool  $endsFree  a home taken off the market owes nothing more, and goes on where it stopped when it comes back
     * @param  int  $open  percent of a package by the day that is for the listing itself; the days use the other part
     * @param  string|null  $for  agent or seller: who may buy it; null for both
     * @param  array{admin: int, levels: list<int>, social: int, raise: int, payout?: int}|null  $split  who earns from it, in hundredths of a percent; null for the usual reward rules
     * @param  list<string>  $types  such as House; empty means every type of these kinds
     * @param  string|null  $until  an offer plan is not sold after this moment
     * @param  int|null  $gift  cents that SRE gives to the group a seller picked; null means the sum in the settings
     */
    public function __construct(public ?Campaign $campaign = null, public int $first = 100, public int $days = 0, public array $kinds = [], public int $credits = 0, public ?int $spot = null, public bool $endsFree = false, public ?int $gift = null, public int $open = 50, public ?string $for = null, public ?array $split = null, public array $types = [], public ?string $until = null) {}

    /** @param array<string, mixed> $saved */
    public static function from(array $saved): self
    {
        return new self(Campaign::tryFrom((string) ($saved['campaign'] ?? '')), (int) ($saved['first'] ?? 100), (int) ($saved['days'] ?? 0), array_values($saved['kinds'] ?? []), (int) ($saved['credits'] ?? 0), isset($saved['spot']) ? (int) $saved['spot'] : null, (bool) ($saved['endsFree'] ?? false), isset($saved['gift']) ? (int) $saved['gift'] : null, (int) ($saved['open'] ?? 50), $saved['for'] ?? null, self::split($saved['split'] ?? null), array_values($saved['types'] ?? []), $saved['until'] ?? null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['campaign' => $this->campaign?->value, 'first' => $this->first, 'days' => $this->days, 'kinds' => $this->kinds, 'credits' => $this->credits, 'spot' => $this->spot, 'endsFree' => $this->endsFree, 'gift' => $this->gift, 'open' => $this->open, 'for' => $this->for, 'split' => $this->split, 'types' => $this->types, 'until' => $this->until];
    }

    /** @return array{admin: int, levels: list<int>, social: int, raise: int, payout?: int}|null */
    private static function split(mixed $saved): ?array
    {
        return is_array($saved) ? ['admin' => (int) $saved['admin'], 'levels' => array_values(array_map(intval(...), $saved['levels'])), 'social' => (int) $saved['social'], 'raise' => (int) $saved['raise'], ...(isset($saved['payout']) ? ['payout' => (int) $saved['payout']] : [])] : null;
    }

    /** A rental pays its first payment and nothing after. */
    public function full(int $fee): int
    {
        return $this->campaign?->isRental() ? $this->first($fee) : $fee;
    }

    public function first(int $fee): int
    {
        return intdiv($fee * $this->first + 50, 100);
    }

    /** Paid in full at the start, counted by the day, and unused days go back. */
    public function byRate(): bool
    {
        return $this->campaign?->byDay() === true && $this->first === 100 && $this->days > 0 && $this->open < 100;
    }

    /** The part for the listing itself, of what was paid. */
    public function open(int $paid): int
    {
        return intdiv($paid * $this->open + 50, 100);
    }

    public function fits(bool $rental, string $kind): bool
    {
        return $this->campaign?->isRental() === $rental && ($this->kinds === [] || in_array($kind, $this->kinds, true));
    }

    public function isOver(): bool
    {
        return $this->until !== null && CarbonImmutable::parse($this->until)->isPast();
    }

    public function sells(?string $to): bool
    {
        return $to === null || $this->for === null || $this->for === $to;
    }

    public function words(): string
    {
        return ($this->byRate() ? $this->rate() : $this->campaign?->words($this->first, $this->days, $this->endsFree)) ?? 'Paid once.';
    }

    /** Said in full before anyone pays. */
    private function rate(): string
    {
        return "Paid in full now. {$this->open}% is for the listing. The other ".(100 - $this->open)."% counts day by day for {$this->days} days, most on the first day. Sell sooner, and the unused days go back to you by themselves, to the card or account you paid with. A pause does not count."
            .($this->endsFree ? ' If you stop for good, the unused days go back too.' : ' If you take the home off for good, nothing goes back.');
    }
}
