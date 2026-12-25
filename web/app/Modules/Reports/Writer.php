<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Market\Contracts\PriceRange;
use App\Modules\Market\Contracts\SuburbFacts;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use Carbon\CarbonImmutable;

/**
 * Puts a report together. Every kind has the same parts, so the page, the PDF and the shared link never differ.
 *
 * A sheet has: title, under, by, day, numbers, parts and notes. A part is bars, a line, a range or a table.
 */
final readonly class Writer
{
    public function __construct(private PriceRange $range, private SuburbFacts $suburbs, private PublicPeople $people, private TeamNumbers $team, private HomeViews $views, private LeadFacts $leads, private HomeLists $lists, private ShareTrail $trail, private OpenTimes $times) {}

    /**
     * What homes like this sold for, for someone who thinks about selling.
     *
     * @param  array{kind: string, suburb: string, beds: int|null, baths: int|null, cars: int|null, land: int|null}  $facts
     * @param  list<int>  $leftOut
     * @return array<string, mixed>|string the sheet, or why there is none
     */
    public function price(User $user, ?int $agency, array $facts, string $address, string $suburb, string $state, array $leftOut, ?string $for, ?string $words): array|string
    {
        $found = $this->range->ask($facts, $state, $leftOut);

        if ($found['answer'] === null) {
            return (string) $found['problem'];
        }

        $answer = $found['answer'];
        $dollars = fn (int $sum): string => '$'.number_format($sum);
        $prices = $this->suburbs->of($facts['suburb']);
        $line = array_values(array_filter($prices['lines'] ?? [], fn (array $one): bool => $one['kind'] === $facts['kind']))[0] ?? null;
        $rooms = collect(['beds' => 'bed', 'baths' => 'bath', 'cars' => 'car'])->map(fn (string $word, string $key): ?string => $facts[$key] === null ? null : "{$facts[$key]} {$word}")->push($facts['land'] === null ? null : number_format($facts['land']).' m² land')->filter()->implode(', ');
        $sources = implode(', ', array_unique(array_filter([...array_column($answer['sales'], 'from'), $line['credit']['name'] ?? null])));

        return $this->sheet($user, $agency, $address, implode('. ', array_filter([$suburb, $rooms, $for === null ? null : "For {$for}"])), [
            ['label' => 'Homes like this sold for', 'value' => $dollars($answer['low']).' to '.$dollars($answer['high']), 'note' => $answer['why']],
            ['label' => 'Sales used', 'value' => (string) count($answer['sales']), 'note' => "Last {$answer['months']} months"],
            ...($line === null ? [] : [['label' => 'Middle price in the suburb', 'value' => $dollars($line['now']), 'note' => $line['change'] === null ? 'Until '.CarbonImmutable::parse($line['until'])->format('F Y') : ($line['change'] >= 0 ? '+' : '')."{$line['change']}% in a year"]]),
        ], [
            ['type' => 'range', 'title' => 'The range', 'low' => $answer['low'], 'middle' => $answer['middle'], 'high' => $answer['high'], 'prices' => array_column($answer['sales'], 'price')],
            ...($words === null ? [] : [['type' => 'words', 'title' => 'What I think', 'text' => $words]]),
            ['type' => 'table', 'title' => 'The sales behind it', 'head' => ['Home', 'Sold', 'Price', 'Like yours'], 'rows' => array_map(fn (array $one): array => [$one['address'], CarbonImmutable::parse($one['soldOn'])->format('j M Y'), $dollars($one['price']), ucfirst(strtolower(implode(', ', $one['why'])))], $answer['sales'])],
            ...($line === null ? [] : [['type' => 'line', 'title' => $line['isRent'] ? 'Rent in the suburb' : 'Middle price in the suburb', 'unit' => '$', 'labels' => array_map(fn (array $one): string => CarbonImmutable::parse($one['at'])->format($line['span'] === 'year' ? 'Y' : 'M Y'), $line['points']), 'values' => array_column($line['points'], 'price')]]),
        ], [
            'This shows what other homes sold for. It is not a valuation, not advice, and not a promise of a price.',
            ...($found['test'] === null ? [] : ["Our own test in {$state}: {$found['test']['close']} of 100 homes sold within 15% of the middle of our range."]),
            "Sales and prices from {$sources}.",
        ]);
    }

    /**
     * How one home does, in numbers. No names of buyers, so an agent can give it to the seller.
     *
     * @return array<string, mixed>
     */
    public function home(User $user, ?int $agency, int $id, int $days): array
    {
        $home = $this->times->home($id) ?? abort(404);
        [$to, $from] = [CarbonImmutable::now(), CarbonImmutable::now()->subDays($days - 1)->startOfDay()];
        $facts = $this->leads->ofHome($id);
        $looked = $this->views->days($id, $days);
        $asked = $this->leads->days($id, $days);
        $shares = $this->trail->ofHome($id, $from, $to);
        $next = $this->times->next($id);
        // A bar for each day is too much for two or three months.
        $step = $days > 31 ? 7 : 1;
        $bars = array_chunk($looked, $step, true);

        return $this->sheet($user, $agency, $home->fullAddress, "The last {$days} days. {$home->price}", [
            ['label' => 'People looked', 'value' => number_format(array_sum($looked)), 'note' => 'One person counts once a day'],
            ['label' => 'Asked', 'value' => number_format(array_sum($asked)), 'note' => "{$facts['all']} ever"],
            ['label' => 'Saved it', 'value' => number_format($this->lists->saves($id)), 'note' => 'Now'],
            ['label' => 'Came to see it', 'value' => number_format($facts['came']), 'note' => "{$facts['booked']} booked, {$facts['liked']} liked it"],
            ['label' => 'People brought by shares', 'value' => number_format($shares['people']), 'note' => "{$shares['links']} shares"],
        ], [
            ['type' => 'bars', 'title' => $step === 1 ? 'People who looked each day' : 'People who looked each week', 'labels' => array_map(fn (array $some): string => CarbonImmutable::parse((string) array_key_first($some))->format('j M'), $bars), 'values' => array_map(array_sum(...), $bars)],
            ['type' => 'table', 'title' => 'Coming open times', 'head' => ['Day', 'Time'], 'rows' => array_map(fn (OpenTime $one): array => [$one->start->setTimezone($home->zone)->format('l j F'), $one->start->setTimezone($home->zone)->format('g:i a').' to '.$one->end->setTimezone($home->zone)->format('g:i a')], array_slice($next, 0, 6))],
        ], ['Numbers from Social Real Estate only. Visits to other websites are not in here.']);
    }

    /**
     * @param  list<int>|null  $only
     * @return array<string, mixed>
     */
    public function team(User $user, int $agency, int $days, ?array $only, bool $isTeam): array
    {
        [$from, $to] = [CarbonImmutable::now()->subDays($days), CarbonImmutable::now()];
        [$now, $old] = [$this->team->rows($agency, $from, $to, $only), $this->team->rows($agency, $from->subDays($days), $from, $only)];
        [$sum, $before] = [$this->team->sum($now['people'], $now['wait']), $this->team->sum($old['people'], $old['wait'])];
        $quiet = $this->team->quiet($agency, $only);
        $wait = fn (?int $minutes): string => match (true) {
            $minutes === null => 'None yet', $minutes < 60 => "{$minutes} min", $minutes < 2880 => round($minutes / 60, 1).' h', default => round($minutes / 1440).' days'
        };
        $people = array_values(array_filter($now['people'], fn (array $one): bool => $one['id'] > 0));

        return $this->sheet($user, $agency, $isTeam ? 'Team report' : "Results of {$user->name}", "The last {$days} days", [
            ['label' => 'Sold', 'value' => number_format($sum['sold']), 'note' => "{$before['sold']} in the {$days} days before"],
            ['label' => 'Value of sales', 'value' => '$'.number_format($sum['value']), 'note' => '$'.number_format($before['value']).' before'],
            ['label' => 'On the market', 'value' => number_format($sum['market']), 'note' => "{$sum['added']} new"],
            ['label' => 'Leads', 'value' => number_format($sum['leads']), 'note' => "{$before['leads']} before"],
            ['label' => 'Usual answer', 'value' => $wait($sum['wait']), 'note' => $sum['waiting'] === 0 ? 'Nobody waits' : "{$sum['waiting']} wait now"],
        ], [
            ...($isTeam ? [
                ['type' => 'bars', 'title' => 'Sold by agent', 'labels' => array_column($sold = array_slice(array_values(array_filter($people, fn (array $one): bool => $one['sold'] > 0)), 0, 10), 'name'), 'values' => array_column($sold, 'sold')],
                ['type' => 'table', 'title' => 'By agent', 'head' => ['Agent', 'On the market', 'Leads', 'Answer', 'Open homes', 'Sold', 'Value'], 'rows' => array_map(fn (array $one): array => [$one['name'], (string) $one['market'], (string) $one['leads'], $wait($one['wait']), (string) $one['opens'], (string) $one['sold'], '$'.number_format($one['value'])], $people)],
            ] : []),
            ['type' => 'table', 'title' => 'Homes with no question in 30 days', 'head' => ['Home', 'Live since'], 'rows' => array_map(fn (array $one): array => [$one['title'], $one['at'] === null ? '' : CarbonImmutable::parse($one['at'])->format('j M Y')], array_slice($quiet, 0, 20))],
        ], ['Numbers from Social Real Estate only.']);
    }

    /**
     * @param  list<array{label: string, value: string, note: string}>  $numbers
     * @param  list<array<string, mixed>>  $parts
     * @param  list<string>  $notes
     * @return array<string, mixed>
     */
    private function sheet(User $user, ?int $agencyId, string $title, string $under, array $numbers, array $parts, array $notes): array
    {
        $agent = $this->people->agents([$user->id])[$user->id] ?? null;
        $agency = $agencyId === null ? null : ($this->people->agencies([$agencyId])[$agencyId] ?? null);
        // An empty table or a chart of nothing says nothing.
        $parts = array_values(array_filter($parts, fn (array $one): bool => match ($one['type']) {
            'table' => $one['rows'] !== [], 'bars', 'line' => array_sum($one['values']) > 0, default => true
        }));

        return ['title' => $title, 'under' => $under, 'day' => now('Australia/Melbourne')->toDateString(), 'by' => ['name' => $user->name, 'photo' => $agent['photo'] ?? null, 'phone' => $agent['phone'] ?? $agency['phone'] ?? null, 'agency' => $agency['name'] ?? null, 'logo' => $agency['logo'] ?? null, 'colour' => $agency['colour'] ?? null], 'numbers' => $numbers, 'parts' => $parts, 'notes' => $notes];
    }
}
