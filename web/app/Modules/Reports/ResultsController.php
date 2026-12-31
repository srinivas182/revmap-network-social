<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** An agency's own numbers. No sample figures, and every number opens its records. */
final class ResultsController
{
    private const DAYS = [30, 90, 365];

    private const OF_HOMES = ['market' => 'On the market', 'added' => 'New on the market', 'sold' => 'Sold', 'opens' => 'Open homes'];

    private const OF_LEADS = ['leads' => 'Leads', 'waiting' => 'Waiting for an answer', 'won' => 'Leads that ended in a sale'];

    private const NOTES = 'You write short notes for the weekly meeting of an Australian real estate agency. Use only the facts given. Never invent a number, a reason or a name. Never judge a person: say what the numbers show and suggest one next step. Plain, friendly English, no emojis. '
        .'Write three short parts with these headings, each on its own line: Going well, To talk about, This week. Under each, at most three lines that start with a dash.';

    public function __construct(private readonly CurrentRole $current, private readonly AgencyListings $homes, private readonly LeadFacts $leads, private readonly AgencyDirectory $directory, private readonly TeamNumbers $numbers) {}

    public function index(#[CurrentUser] User $user, Request $request, AiDesk $desk): Response
    {
        $agency = $this->agency();
        [$days, $office, $only] = $this->scope($user, $request);
        [$from, $to] = [CarbonImmutable::now()->subDays($days), CarbonImmutable::now()];
        $rows = $this->numbers->rows($agency, $from, $to, $only);
        $months = array_map(fn (int $ago): string => CarbonImmutable::now('Australia/Melbourne')->startOfMonth()->subMonths($ago)->format('Y-m'), range(11, 0));
        $start = CarbonImmutable::parse("{$months[0]}-01", 'Australia/Melbourne')->utc();
        [$sold, $asked] = [$this->homes->soldByMonth($agency, $start, $only), $this->leads->byMonth($agency, $start, $only)];

        return Inertia::render('reports/results', [
            'days' => $days, 'periods' => self::DAYS, 'offices' => $this->seesAll() ? $this->directory->offices($agency) : [], 'office' => $office, 'seesAll' => $this->seesAll(),
            'now' => $this->numbers->sum($rows['people'], $rows['wait']), 'before' => $this->numbers->sum(...array_values(Arr::only($this->numbers->rows($agency, $from->subDays($days), $from, $only), ['people', 'wait']))),
            'people' => $rows['people'], 'months' => array_map(fn (string $month): array => ['at' => $month, 'sold' => $sold[$month] ?? 0, 'leads' => $asked[$month] ?? 0], $months),
            'status' => $this->homes->byStatus($agency, $only), 'shared' => $this->seesAll() ? 0 : count($this->homes->besides($user->id)), 'types' => $this->leads->byType($agency, $from, $to, $only),
            'quiet' => $this->numbers->quiet($agency, $only), 'ai' => $desk->offer($user, $agency),
        ]);
    }

    public function records(#[CurrentUser] User $user, Request $request): Response
    {
        $agency = $this->agency();
        [$days, $office, $only] = $this->scope($user, $request);
        $what = $request->validate(['what' => ['required', Rule::in([...array_keys(self::OF_HOMES), ...array_keys(self::OF_LEADS), 'quiet'])]])['what'];
        $agent = $request->filled('agent') ? $request->integer('agent') : null;
        $roster = $this->directory->roster($agency);
        abort_if($agent !== null && ! isset($roster[$agent]) || ($agent !== null && $only !== null && ! in_array($agent, $only, true)), 404);
        $agents = $agent === null ? $only : [$agent];
        [$from, $to] = [CarbonImmutable::now()->subDays($days), CarbonImmutable::now()];
        $isLead = isset(self::OF_LEADS[$what]);
        $found = $what === 'quiet' ? $this->numbers->quiet($agency, $agents) : ($isLead ? $this->leads->records($agency, $what, $from, $to, $agents) : $this->homes->records($agency, $what, $from, $to, $agents));

        return Inertia::render('reports/records', [
            'title' => $what === 'quiet' ? 'Homes with no question in 30 days' : (self::OF_HOMES + self::OF_LEADS)[$what], 'who' => $agent === null ? null : $roster[$agent]['name'], 'days' => in_array($what, ['market', 'waiting', 'quiet'], true) ? null : $days,
            'back' => '/results?'.http_build_query(array_filter(['days' => $days, 'office' => $office])),
            'records' => array_map(fn (array $one): array => [...$one, 'at' => match (true) {
                $one['at'] === null => null, strlen($one['at']) === 10 => $one['at'], default => CarbonImmutable::parse($one['at'])->setTimezone('Australia/Melbourne')->toDateString()
            }, 'agent' => $roster[$one['agent'] ?? 0]['name'] ?? 'Nobody', 'href' => ($isLead ? '/leads/' : '/listings/').$one['id']], $found),
        ]);
    }

    /** Names never go to the AI. It writes about Agent 1, and we put the name back. */
    public function notes(#[CurrentUser] User $user, Request $request, AiDesk $desk): JsonResponse
    {
        $agency = $this->agency();
        abort_unless($this->seesAll(), 403);
        [$days, , $only] = $this->scope($user, $request);
        [$from, $to] = [CarbonImmutable::now()->subDays($days), CarbonImmutable::now()];
        ['people' => $people, 'wait' => $wait] = $this->numbers->rows($agency, $from, $to, $only);
        ['people' => $old, 'wait' => $oldWait] = $this->numbers->rows($agency, $from->subDays($days), $from, $only);
        $line = fn (string $name, array $one): string => "{$name}: {$one['market']} homes on the market, {$one['added']} new, {$one['sold']} sold, {$one['opens']} open homes held, {$one['leads']} leads, {$one['waiting']} leads waiting now, usual reply time ".($one['wait'] === null ? 'not known' : "{$one['wait']} minutes").'.';
        $names = [];
        $facts = ["The last {$days} days.", $line('Whole team', $this->numbers->sum($people, $wait)), $line('Whole team, the '.$days.' days before', $this->numbers->sum($old, $oldWait)), 'Homes with no question in 30 days: '.count($this->numbers->quiet($agency, $only)).'.'];

        foreach (array_values(array_filter($people, fn (array $one): bool => $one['id'] > 0 && $one['here'])) as $at => $one) {
            $names['Agent '.($at + 1)] = $one['name'];
            $facts[] = $line('Agent '.($at + 1), $one);
        }

        $reply = $desk->ask($user, $agency, Task::TeamNotes, self::NOTES, implode("\n", $facts), 160);

        // The longest number first, so Agent 1 never eats Agent 12.
        return response()->json(['text' => $reply->text === null ? null : strtr(trim($reply->text), array_reverse($names, true)), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    /** @return array{int, int|null, list<int>|null} days, office and the only agents to count */
    private function scope(User $user, Request $request): array
    {
        $days = in_array($request->integer('days'), self::DAYS, true) ? $request->integer('days') : 30;

        if (! $this->seesAll()) {
            return [$days, null, [$user->id]];
        }

        $office = $request->filled('office') && isset($this->directory->offices($this->agency())[$request->integer('office')]) ? $request->integer('office') : null;

        return [$days, $office, $office === null ? null : array_keys(array_filter($this->directory->roster($this->agency()), fn (array $one): bool => $one['office'] === $office))];
    }

    /** An agent sees their own numbers. Owners and office staff see the team. */
    private function seesAll(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }

    private function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }
}
