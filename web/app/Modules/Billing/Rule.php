<?php

declare(strict_types=1);

namespace App\Modules\Billing;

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
     * @param  int|null  $gift  cents that SRE gives to the group a seller picked; null means the sum in the settings
     */
    public function __construct(public ?Campaign $campaign = null, public int $first = 100, public int $days = 0, public array $kinds = [], public int $credits = 0, public ?int $spot = null, public bool $endsFree = false, public ?int $gift = null) {}

    /** @param array<string, mixed> $saved */
    public static function from(array $saved): self
    {
        return new self(Campaign::tryFrom((string) ($saved['campaign'] ?? '')), (int) ($saved['first'] ?? 100), (int) ($saved['days'] ?? 0), array_values($saved['kinds'] ?? []), (int) ($saved['credits'] ?? 0), isset($saved['spot']) ? (int) $saved['spot'] : null, (bool) ($saved['endsFree'] ?? false), isset($saved['gift']) ? (int) $saved['gift'] : null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['campaign' => $this->campaign?->value, 'first' => $this->first, 'days' => $this->days, 'kinds' => $this->kinds, 'credits' => $this->credits, 'spot' => $this->spot, 'endsFree' => $this->endsFree, 'gift' => $this->gift];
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

    public function fits(bool $rental, string $kind): bool
    {
        return $this->campaign?->isRental() === $rental && ($this->kinds === [] || in_array($kind, $this->kinds, true));
    }

    public function words(): string
    {
        return $this->campaign?->words($this->first, $this->days, $this->endsFree) ?? 'Paid once.';
    }
}
