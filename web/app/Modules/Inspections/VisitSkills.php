<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Features\Features;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\Plan;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use App\Platform\Support\PlainTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/** "Which inspections do I have today?" and "Add an open home at 12 High Street on Saturday at 11am". */
final readonly class VisitSkills implements ProvidesSkills
{
    public function __construct(private OpenTimes $times, private Features $features) {}

    public function skills(Asker $asker): array
    {
        return match (true) {
            $this->runs($asker) => [
                new Skill('visits.look', 'Show the inspections and open homes that they run. "Which inspections do I have on Saturday?"', ['day' => 'YYYY-MM-DD, only if they name one day'], false),
                new Skill('visits.add', 'Add an open home. "Open 12 High Street on Saturday at 11am for 30 minutes"', ['home' => 'the street or address', 'when' => 'the day and time as they said it, such as saturday 11am', 'minutes' => '15, 20, 30, 45 or 60; 30 if they do not say']),
            ],
            $this->visits($asker) => [new Skill('visits.look', 'Show the homes that they booked to visit. "When is my next visit?"', [], false)],
            default => [],
        };
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        if ($this->runs($asker) && preg_match('/^(?:please )?(?:add|create|make|set up|plan|book)(?: an?| the)?(?: new)? (?:open home|inspection|open)\b(?: (?:at|for|in|on))?\s*(.*)$/iu', trim($words, " \t?!."), $part) === 1) {
            preg_match('/\bfor (15|20|30|45|60) ?min\w*/i', $part[1], $long);
            $rest = (string) preg_replace('/\bfor \d+ ?min\w*/i', '', $part[1]);
            $home = PlainTime::read($rest, self::today())['title'];

            return new Wish('visits.add', ['home' => trim($home, ' ,'), 'when' => $rest, 'minutes' => $long[1] ?? '30']);
        }

        if ((! $this->runs($asker) && ! $this->visits($asker)) || preg_match('/\b(inspections?|open homes?|opens|visits?|visitors|viewings?)\b/i', $words) !== 1 || preg_match('/\b(what|which|when|who|show|list|any|how many|my|do i have)\b/i', $words) !== 1 || preg_match('/\b(how (do|can|to)|add|create|make|book|cancel|move|note|task|workflow|cost)\b/i', $words) === 1) {
            return null;
        }

        $today = self::today();

        return new Wish('visits.look', ['day' => match (true) {
            preg_match('/\btoday\b/i', $words) === 1 => $today->toDateString(), preg_match('/\btomorrow\b/i', $words) === 1 => $today->addDay()->toDateString(),
            preg_match('/\b(mon|tues|wednes|thurs|fri|satur|sun)day\b/i', $words, $part) === 1 => $today->next($part[0])->toDateString(), default => '',
        }]);
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $asker->user ?? throw new NotClear('Please sign in first.');

        if (! $this->runs($asker)) {
            $mine = Booking::query()->where('person_id', $user->id)->coming()->orderBy('starts_at')->limit(6)->get();
            $rows = array_values($mine->map(fn (Booking $one): array => $this->row($one->listing_id, $one->starts_at, $one->status === 'asked' ? 'Waits for a yes' : 'Booked', '/my-visits'))->all());

            return new Found($rows === [] ? 'You have no visits booked.' : 'You have '.count($rows).' '.Str::plural('visit', count($rows)).' to come.', 90, items: $rows, steps: [['kind' => 'link', 'label' => 'Open my visits', 'href' => '/my-visits']]);
        }

        $day = self::day($said['day'] ?? '');
        $from = $day ?? CarbonImmutable::now();
        $to = $day === null ? $from->addDays(7) : $day->endOfDay();
        $stops = [];

        foreach ($this->times->of($user, $asker->role, $from->utc(), $to->utc()) as $one) {
            $stops[] = [$one->start, 'Open home, '.((int) Booking::query()->where('visit_id', $one->id)->where('status', 'booked')->sum('people')).' booked', $one->homeId];
        }

        foreach (Booking::query()->ranBy($user, $asker->role)->where('is_private', true)->whereIn('status', ['asked', 'booked'])->whereBetween('starts_at', [$from->utc(), $to->utc()])->limit(50)->get() as $one) {
            $stops[] = [$one->starts_at, $one->status === 'asked' ? "{$one->name} asks for a visit" : "Private visit, {$one->name}", $one->listing_id];
        }

        usort($stops, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $when = $day === null ? 'in the next 7 days' : 'on '.$day->format('l j F');

        return new Found($stops === [] ? "You have no inspections {$when}." : 'You have '.count($stops).' '.Str::plural('inspection', count($stops))." {$when}.", 90, items: array_map(fn (array $one): array => $this->row($one[2], $one[0], $one[1], '/inspections'), array_slice($stops, 0, 8)), steps: [['kind' => 'link', 'label' => 'Open inspections', 'href' => '/inspections']]);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        $user = $this->mayAdd($asker);
        $words = Str::lower(trim($said['home'] ?? ''));
        $homes = $this->times->homes($user, $asker->role);
        $homes === [] && throw new NotClear('You have no home here where times can be added. Homes from your CRM get their times from the CRM.');
        $fit = array_filter($homes, fn (string $one): bool => $words !== '' && Str::contains(Str::lower($one), $words));
        $fit === [] && throw new NotClear($words === '' ? 'For which home? Say the street.' : "I found no home at \"{$said['home']}\" where you can add times. Homes from your CRM get their times from the CRM.", 'home');
        $minutes = in_array((int) ($said['minutes'] ?? 30), [15, 20, 30, 45, 60], true) ? (int) ($said['minutes'] ?? 30) : 30;
        $plans = [];

        foreach (array_slice($fit, 0, 4, true) as $id => $address) {
            $start = $this->said($id, $said['when'] ?? '');
            $plans[] = new Plan('Add an open home', ['Home' => $address, 'When' => $start->format('l j F, g:i a'), 'How long' => "{$minutes} minutes"], ['home' => $id, 'day' => $start->toDateString(), 'start' => $start->format('H:i'), 'minutes' => $minutes], 'Add it');
        }

        return $plans;
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        $user = $this->mayAdd($asker);
        $id = (int) $exact['home'];
        isset($this->times->homes($user, $asker->role)[$id]) || throw new NotClear('You cannot add times to this home any more.');
        $start = $this->start($id, (string) $exact['day'], (string) $exact['start'])->utc();
        $this->times->put($id, null, $start, $start->addMinutes((int) $exact['minutes']));

        return new Done('Added. Buyers can book it now.', 'Open inspections', '/inspections');
    }

    private function mayAdd(Asker $asker): User
    {
        return $asker->user !== null && $this->runs($asker) ? $asker->user : throw new NotClear('Inspections are not open for you in this role.');
    }

    private function said(int $home, string $when): CarbonImmutable
    {
        $read = PlainTime::read("x {$when}", self::today());

        return $read['due_on'] === null || $read['due_at'] === null ? throw new NotClear('On which day, and at what time? Say it like: Saturday at 11am.', 'when') : $this->start($home, $read['due_on'], $read['due_at']);
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Australia/Melbourne')->startOfDay();
    }

    private function start(int $home, string $day, string $time): CarbonImmutable
    {
        $date = self::day($day) ?? throw new NotClear('On which day, and at what time? Say it like: Saturday at 11am.');
        preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time) === 1 || throw new NotClear('At what time? Say it like: 11am.');
        $start = CarbonImmutable::parse("{$date->toDateString()} {$time}", $this->times->home($home)->zone ?? 'Australia/Melbourne');

        return $start->isPast() || $start->gt(now()->addMonths(6)) ? throw new NotClear('Choose a day in the next six months.') : $start;
    }

    /** @return array{title: string, detail: string, action: string, href: string} */
    private function row(int $home, CarbonImmutable $start, string $what, string $href): array
    {
        $place = $this->times->home($home);

        return ['title' => $start->setTimezone($place->zone ?? 'Australia/Melbourne')->format('D j M, g:i a'), 'detail' => ($place->fullAddress ?? 'A home').". {$what}", 'action' => 'Open', 'href' => $href];
    }

    private static function day(string $day): ?CarbonImmutable
    {
        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? CarbonImmutable::parse($day, 'Australia/Melbourne') : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function runs(Asker $asker): bool
    {
        return in_array($asker->role?->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], true) && $asker->role->approved && $asker->role->can(Permission::Inspections) && $this->features->enabled('inspections.on', $asker->user);
    }

    private function visits(Asker $asker): bool
    {
        return $asker->role?->role === Role::Buyer && $this->features->enabled('inspections.on', $asker->user);
    }
}
