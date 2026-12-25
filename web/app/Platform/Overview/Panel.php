<?php

declare(strict_types=1);

namespace App\Platform\Overview;

/** A picture of one thing for the first page of a role: a graph, bars, a goal or homes. Each one answers the question in its title. */
final readonly class Panel
{
    /**
     * @param  string  $kind  columns, bars, parts, goal or homes
     * @param  list<array{label: string, value: int}>  $items  for goal: what there is, then what is wanted
     * @param  list<array<string, mixed>>  $homes  cards as the public sees them
     * @param  bool  $isMoney  the values are cents
     */
    public function __construct(
        public string $title,
        public string $kind,
        public array $items = [],
        public array $homes = [],
        public ?string $note = null,
        public ?string $action = null,
        public ?string $href = null,
        public bool $isMoney = false,
        public int $order = 50,
    ) {}

    public function isEmpty(): bool
    {
        return $this->homes === [] && array_sum(array_column($this->items, 'value')) === 0;
    }

    /**
     * The last eight weeks as columns.
     *
     * @param  iterable<string, mixed>  $totals  the Monday as a date => how many
     * @return list<array{label: string, value: int}>
     */
    public static function weeks(iterable $totals): array
    {
        $totals = collect($totals);

        return array_map(fn (int $ago): array => ['label' => now()->subWeeks($ago)->startOfWeek()->toDateString(), 'value' => (int) ($totals[now()->subWeeks($ago)->startOfWeek()->toDateString()] ?? 0)], range(7, 0));
    }

    /**
     * The last days as columns.
     *
     * @param  iterable<string, mixed>  $totals  the date => how many
     * @return list<array{label: string, value: int}>
     */
    public static function days(iterable $totals, int $most = 28): array
    {
        $totals = collect($totals);

        return array_map(fn (int $ago): array => ['label' => today()->subDays($ago)->toDateString(), 'value' => (int) ($totals[today()->subDays($ago)->toDateString()] ?? 0)], range($most - 1, 0));
    }
}
