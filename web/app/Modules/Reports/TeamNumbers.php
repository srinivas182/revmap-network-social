<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\People\Contracts\AgencyDirectory;
use Carbon\CarbonImmutable;

/** The numbers of an agency by agent. The page and the report count in one way. */
final readonly class TeamNumbers
{
    public function __construct(private AgencyListings $homes, private LeadFacts $leads, private AgencyDirectory $directory) {}

    /**
     * @param  list<int>|null  $only
     * @return array{people: list<array{id: int, name: string, office: int|null, here: bool, market: int, added: int, sold: int, value: int, opens: int, leads: int, waiting: int, wait: int|null, won: int}>, wait: int|null}
     */
    public function rows(int $agency, CarbonImmutable $from, CarbonImmutable $to, ?array $only): array
    {
        $homes = $this->homes->tally($agency, $from, $to, $only);
        $leads = $this->leads->tally($agency, $from, $to, $only);
        $people = [];

        foreach ($this->directory->roster($agency) + [0 => ['name' => 'Nobody', 'office' => null, 'here' => true]] as $id => $one) {
            $mine = [...($homes[$id] ?? ['market' => 0, 'added' => 0, 'sold' => 0, 'value' => 0, 'opens' => 0]), ...($leads['agents'][$id] ?? ['leads' => 0, 'waiting' => 0, 'wait' => null, 'won' => 0])];
            $isIn = $only === null || in_array($id, $only, true);

            // People who left, and homes without an agent, show only when they have something to show.
            if ($isIn && (($one['here'] && $id > 0) || isset($homes[$id]) || isset($leads['agents'][$id]))) {
                $people[] = ['id' => $id, ...$one, ...$mine];
            }
        }

        usort($people, fn (array $a, array $b): int => [$b['sold'], $b['market'], $a['name']] <=> [$a['sold'], $a['market'], $b['name']]);

        return ['people' => $people, 'wait' => $leads['wait']];
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return array{market: int, added: int, sold: int, value: int, opens: int, leads: int, waiting: int, won: int, wait: int|null}
     */
    public function sum(array $people, ?int $wait): array
    {
        $all = fn (string $key): int => (int) array_sum(array_column($people, $key));

        return ['market' => $all('market'), 'added' => $all('added'), 'sold' => $all('sold'), 'value' => $all('value'), 'opens' => $all('opens'), 'leads' => $all('leads'), 'waiting' => $all('waiting'), 'won' => $all('won'), 'wait' => $wait];
    }

    /**
     * On the market for a month or more, and nobody asked about them in that month.
     *
     * @param  list<int>|null  $only
     * @return list<array{id: int, title: string, note: string, at: string|null, agent: int|null}>
     */
    public function quiet(int $agency, ?array $only): array
    {
        $since = CarbonImmutable::now()->subDays(30);
        $homes = array_filter($this->homes->records($agency, 'market', $since, CarbonImmutable::now(), $only), fn (array $one): bool => $one['at'] !== null && CarbonImmutable::parse($one['at'])->lte($since));
        $asked = $this->leads->asked(array_column($homes, 'id'), $since);

        return array_values(array_filter($homes, fn (array $one): bool => ! in_array($one['id'], $asked, true)));
    }
}
