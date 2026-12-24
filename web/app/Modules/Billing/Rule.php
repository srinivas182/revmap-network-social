<?php

declare(strict_types=1);

namespace App\Modules\Billing;

/** What a product does and how it is paid. A copy is kept with each sale, so a later change never touches it. */
final readonly class Rule
{
    /**
     * @param  int  $first  percent paid at the start
     * @param  int  $days  staged: the rest is due after this many days, or when sold. Daily: the rest is spread over them. Advert: how long it shows
     * @param  bool  $endsFree  a home taken off the market owes nothing more
     * @param  bool  $rental  for homes to rent, priced by the weekly rent
     * @param  list<string>  $kinds  kinds of property; empty means every kind
     * @param  int  $credits  AI credits that come with it
     * @param  bool  $early  starts in Early Access instead of live
     * @param  int|null  $spot  an advert's place on the page
     */
    public function __construct(
        public Pays $pays = Pays::Once, public int $first = 100, public int $days = 0, public bool $endsFree = true, public bool $rental = false,
        public array $kinds = [], public int $credits = 0, public bool $early = false, public ?int $spot = null,
    ) {}

    /** @param array<string, mixed> $saved */
    public static function from(array $saved): self
    {
        $pays = Pays::from($saved['pays'] ?? 'once');

        return new self($pays, $pays === Pays::Once ? 100 : (int) ($saved['first'] ?? 50), (int) ($saved['days'] ?? 0), (bool) ($saved['endsFree'] ?? true), (bool) ($saved['rental'] ?? false), array_values($saved['kinds'] ?? []), (int) ($saved['credits'] ?? 0), (bool) ($saved['early'] ?? false), isset($saved['spot']) ? (int) $saved['spot'] : null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['pays' => $this->pays->value, 'first' => $this->first, 'days' => $this->days, 'endsFree' => $this->endsFree, 'rental' => $this->rental, 'kinds' => $this->kinds, 'credits' => $this->credits, 'early' => $this->early, 'spot' => $this->spot];
    }

    public function first(int $total): int
    {
        return $this->pays === Pays::Once ? $total : intdiv($total * $this->first + 50, 100);
    }

    public function fits(bool $rental, string $kind): bool
    {
        return $this->rental === $rental && ($this->kinds === [] || in_array($kind, $this->kinds, true));
    }

    /** Said in full before anyone pays. */
    public function words(): string
    {
        return match ($this->pays) {
            Pays::Once => 'Paid once.',
            Pays::Staged => "{$this->first}% now. The rest after {$this->days} days, or when it is ".($this->rental ? 'let' : 'sold').', if sooner.'.$this->ending(),
            Pays::Daily => "{$this->first}% now. The rest by the day, for up to {$this->days} days. It stops the day the home is ".($this->rental ? 'let' : 'sold').'.'.$this->ending(),
        };
    }

    private function ending(): string
    {
        return $this->endsFree ? ' Take the home off the market, and nothing more is charged.' : ' The rest is also due if the home is taken off the market.';
    }
}
