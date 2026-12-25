<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;

/** For the owner and the office of an agency: who has too much, which homes are quiet, and a summary for the meeting. */
final readonly class TeamHelp implements ProvidesHelp
{
    public function __construct(private TeamNumbers $numbers, private AgencyListings $homes, private Features $features) {}

    public function signs(User $user, RoleContext $role): array
    {
        if (! $this->isFor($user, $role) || $role->agencyId === null) {
            return [];
        }

        [$now, $before] = [$this->rows($role->agencyId, 0), $this->rows($role->agencyId, 30)];
        $signs = [];
        $waiting = array_sum(array_column($now['people'], 'waiting'));

        foreach ($now['people'] as $one) {
            $one['id'] > 0 && $one['waiting'] >= 3 && $waiting <= $one['waiting'] * 2 && count($now['people']) > 1 && $signs[] = new Sign("team.load.{$one['id']}", "{$one['name']} has most of the people who wait", 'Give some to a colleague who has time, or ask what is in the way.', [['Waiting for them', (string) $one['waiting']], ['Waiting in all', (string) $waiting]], "/results/records?what=waiting&agent={$one['id']}", 'See them', 'warn', 2);
        }

        $now['wait'] !== null && $before['wait'] !== null && $now['wait'] >= 60 && $now['wait'] * 2 >= $before['wait'] * 3 && $signs[] = new Sign('team.slower', 'Your team answers more slowly', 'The first answer decides who gets the buyer. Look at who has the most leads.', [['Usual first answer', self::time($now['wait'])], ['30 days before', self::time($before['wait'])]], '/results', 'See the team', 'warn', 2);
        $quiet = $this->numbers->quiet($role->agencyId, null);
        $quiet !== [] && $signs[] = new Sign('team.quiet', count($quiet) === 1 ? 'One home had no question in 30 days' : count($quiet).' homes had no question in 30 days', 'Try a new first photo or headline, or talk with the owner.', [['Quiet homes', (string) count($quiet)], ['First one', $quiet[0]['title']]], '/results/records?what=quiet', 'See them', priority: 3);
        $needing = $this->homes->needing($role->agencyId);
        $needing !== [] && $signs[] = new Sign('team.needing', count($needing) === 1 ? 'One home lacks something buyers look for' : count($needing).' homes lack something buyers look for', 'It takes a few minutes to add.', array_map(fn (array $one): array => [$one['address'], implode(', ', $one['missing'])], array_slice($needing, 0, 3)), "/listings/{$needing[0]['id']}", 'Start with one', priority: 4);

        return $signs;
    }

    public function topics(User $user, RoleContext $role): array
    {
        $agency = $role->agencyId;

        return ! $this->isFor($user, $role) || $agency === null ? [] : [new Topic('team.summary', 'Sum up my team', 'The last 30 days, for your next meeting', fn (): Made => $this->summary($agency))];
    }

    private function summary(int $agency): Made
    {
        [$now, $before] = [$this->rows($agency, 0), $this->rows($agency, 30)];
        [$sum, $old] = [$this->numbers->sum($now['people'], $now['wait']), $this->numbers->sum($before['people'], $before['wait'])];
        $names = [];
        $lines = ["In the last 30 days your team sold {$sum['sold']} homes ({$old['sold']} in the 30 days before), put {$sum['added']} new ones on the market, and got {$sum['leads']} leads ({$old['leads']} before).", "{$sum['waiting']} people wait for an answer now.".($sum['wait'] === null ? '' : ' The usual first answer takes '.self::time($sum['wait']).'.')];

        foreach (array_values(array_filter($now['people'], fn (array $one): bool => $one['id'] > 0 && $one['here'])) as $at => $one) {
            $names['Agent '.($at + 1)] = $one['name'];
            $lines[] = '- Agent '.($at + 1).": {$one['market']} on the market, {$one['sold']} sold, {$one['leads']} leads, {$one['waiting']} waiting";
        }

        krsort($names, SORT_NATURAL);

        return new Made(implode("\n", $lines), 'Write short notes for the weekly meeting. Three parts, each with a plain heading on its own line: Going well, To talk about, This week. At most three lines that start with a dash under each. Say what the numbers show and suggest one next step. Never judge a person.', words: 170, names: $names, links: [['label' => 'See the results', 'href' => '/results']]);
    }

    /** @return array{people: list<array{id: int, name: string, office: int|null, here: bool, market: int, added: int, sold: int, value: int, opens: int, leads: int, waiting: int, wait: int|null, won: int}>, wait: int|null} */
    private function rows(int $agency, int $ago): array
    {
        return $this->numbers->rows($agency, CarbonImmutable::now()->subDays($ago + 30), CarbonImmutable::now()->subDays($ago), null);
    }

    private function isFor(User $user, RoleContext $role): bool
    {
        return in_array($role->role, [Role::Agency, Role::Staff], true) && $role->approved && $role->can(Permission::Reports) && $this->features->enabled('reports.on', $user);
    }

    private static function time(int $minutes): string
    {
        return $minutes < 120 ? "{$minutes} minutes" : intdiv($minutes + 30, 60).' hours';
    }
}
