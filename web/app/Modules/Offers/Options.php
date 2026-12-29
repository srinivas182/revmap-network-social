<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Illuminate\Validation\Rule;

/** What the agent chose for one campaign: who sees what, and when the countdown starts. */
final readonly class Options
{
    public const SEES = ['count' => 'Number of buyers', 'rank' => 'Buyer ranking', 'best' => 'Highest offer', 'values' => 'Offer values', 'firm' => 'Unconditional offers', 'clock' => 'Countdown'];

    /** Prices of others. Only where the state allows them, and never for a tender. */
    public const PRICES = ['rank', 'best', 'values'];

    public const LABELS = ['Offers close', 'Best and final offers', 'Expressions of interest close', 'Tender closes', 'Commercial interest', 'Last chance'];

    /**
     * @param  list<string>  $buyers  what buyers who offered see
     * @param  list<string>  $public  what everyone sees on the page of the home
     * @param  array{offers: int, days: int, at: string}|null  $starts  the countdown starts after this many offers
     */
    public function __construct(public array $buyers = [], public array $public = [], public ?string $label = null, public ?array $starts = null, public bool $isFirm = false, public ?int $deposit = null, public bool $isNear = true) {}

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'options' => ['nullable', 'array:buyers,public,label,starts,firm,deposit,near'],
            'options.buyers' => ['nullable', 'array'], 'options.buyers.*' => [Rule::in(array_keys(self::SEES))], 'options.public' => ['nullable', 'array'], 'options.public.*' => [Rule::in(array_keys(self::SEES))],
            'options.label' => ['nullable', 'string', 'max:40'], 'options.firm' => ['nullable', 'boolean'], 'options.near' => ['nullable', 'boolean'], 'options.deposit' => ['nullable', 'integer', 'min:1000', 'max:100000000'],
            'options.starts' => ['nullable', 'array:offers,days,at'], 'options.starts.offers' => ['required_with:options.starts', 'integer', 'min:1', 'max:50'], 'options.starts.days' => ['required_with:options.starts', 'integer', 'min:1', 'max:60'], 'options.starts.at' => ['required_with:options.starts', 'date_format:H:i'],
        ];
    }

    /** @param array<string, mixed> $said */
    public static function read(array $said, string $method, bool $mayShowPrices): self
    {
        $may = fn (mixed $list): array => array_values(array_filter(array_keys(self::SEES), fn (string $one): bool => in_array($one, (array) $list, true) && ($one === 'clock' || $method !== 'tender') && ($mayShowPrices && $method === 'treaty' || ! in_array($one, self::PRICES, true))));
        $starts = $said['starts'] ?? null;

        return new self($may($said['buyers'] ?? []), $may($said['public'] ?? []), filled($said['label'] ?? null) ? trim((string) $said['label']) : null, $starts === null ? null : ['offers' => (int) $starts['offers'], 'days' => (int) $starts['days'], 'at' => (string) $starts['at']], (bool) ($said['firm'] ?? false), isset($said['deposit']) ? (int) $said['deposit'] : null, (bool) ($said['near'] ?? true));
    }

    public static function of(Round $round): self
    {
        $saved = $round->options;

        if ($saved === null) {
            // Rounds from before: everyone saw the same.
            $all = [...($round->shows === 'none' ? [] : ['count']), ...($round->shows === 'best' ? ['best'] : []), ...($round->has_clock ? ['clock'] : [])];

            return new self($all, $all);
        }

        return new self($saved['buyers'] ?? [], $saved['public'] ?? [], $saved['label'] ?? null, $saved['starts'] ?? null, (bool) ($saved['firm'] ?? false), $saved['deposit'] ?? null, (bool) ($saved['near'] ?? true));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['buyers' => $this->buyers, 'public' => $this->public, 'label' => $this->label, 'starts' => $this->starts, 'firm' => $this->isFirm, 'deposit' => $this->deposit, 'near' => $this->isNear];
    }

    /** What stands in the old column, which other pages still read. */
    public function shows(): string
    {
        return in_array('best', $this->buyers, true) ? 'best' : (in_array('count', $this->buyers, true) ? 'count' : 'none');
    }
}
