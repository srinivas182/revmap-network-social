<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Regions\Area;
use App\Platform\Regions\ProvidesRegion;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The first agencies. Everyone who works there sees what is open for pilot agencies, and tells us each day how it goes. */
final readonly class Pilot
{
    public const ZONE = 'Australia/Melbourne';

    public function __construct(private AgencyDirectory $directory, private ModuleRegistry $modules, private Container $container, private Audit $audit, private Notifier $notifier) {}

    public function add(int $agencyId, string $from): void
    {
        DB::transaction(function () use ($agencyId, $from): void {
            DB::table('pilot_agencies')->upsert(['agency_id' => $agencyId, 'starts_on' => $from, 'created_at' => now(), 'ended_at' => null], ['agency_id'], ['starts_on', 'ended_at']);
            $this->mark($agencyId);
            $this->audit->record('launch.pilot-added', "agency:{$agencyId}");
        });

        $this->tell($agencyId, $from);
    }

    /** Everyone who works there hears it by an alert and an email, once for each first day. */
    private function tell(int $agencyId, string $from): void
    {
        $day = CarbonImmutable::parse($from)->format('j F');
        $words = "You see parts of SRE before others do. From {$day}, work as you always do. Each afternoon we ask how the day was, and someone at SRE reads it the next morning.";

        foreach (User::query()->whereIn('id', array_keys($this->directory->everyone($agencyId)))->get() as $user) {
            $this->notifier->tell($user, new Alert(AlertKind::Support, "pilot.start.{$agencyId}.{$from}", 'Your agency is in the SRE pilot', $words, '/pilot', new Letter('Your agency is in the SRE pilot', 'You are one of the first', $user->firstName(), [$words, 'The pilot page shows how far you are and what we answered. The owner says there when your agency is ready to go live.'], button: 'Open the pilot page', link: url('/pilot'), key: 'pilot.start')));
        }
    }

    public function end(int $agencyId): void
    {
        DB::transaction(function () use ($agencyId): void {
            DB::table('pilot_agencies')->where('agency_id', $agencyId)->update(['ended_at' => now()]);
            $this->mark($agencyId);
            $this->audit->record('launch.pilot-ended', "agency:{$agencyId}");
        });
    }

    /** Whoever joins a pilot agency joins the pilot, and whoever leaves it leaves. */
    public function mark(int $agencyId): void
    {
        $people = array_keys($this->directory->everyone($agencyId));
        $isOn = DB::table('pilot_agencies')->where('agency_id', $agencyId)->whereNull('ended_at')->exists();

        if ($isOn) {
            User::query()->whereIn('id', $people)->where('is_pilot', false)->update(['is_pilot' => true]);

            return;
        }

        $this->unmark($people);
    }

    /** @param list<int> $people */
    public function unmark(array $people): void
    {
        $still = [];

        foreach (DB::table('pilot_agencies')->whereNull('ended_at')->pluck('agency_id') as $one) {
            $still += $this->directory->everyone((int) $one);
        }

        User::query()->whereIn('id', array_diff($people, array_keys($still)))->where('is_pilot', true)->update(['is_pilot' => false]);
    }

    /** The pilot agency of this person, where they are now. */
    public function of(?int $agencyId): ?stdClass
    {
        return $agencyId === null ? null : DB::table('pilot_agencies')->where('agency_id', $agencyId)->whereNull('ended_at')->first();
    }

    public static function today(): string
    {
        return now(self::ZONE)->toDateString();
    }

    public function agreed(): int
    {
        return DB::table('pilot_agencies')->whereNull('ended_at')->whereNotNull('agreed_at')->count();
    }

    public function longest(): int
    {
        $first = DB::table('pilot_agencies')->whereNull('ended_at')->min('starts_on');

        return $first === null ? 0 : max(0, (int) CarbonImmutable::parse((string) $first)->diffInDays(CarbonImmutable::parse(self::today())));
    }

    /** @return list<array{id: int, name: string, from: string, days: int, agreedAt: string|null, mood: float|null, bad: int, steps: list<array{label: string, at: string|null}>, moods: list<array{at: string, mood: int|null}>}> */
    public function agencies(): array
    {
        $all = DB::table('pilot_agencies')->whereNull('ended_at')->orderBy('starts_on')->orderBy('agency_id')->get();
        $ids = array_values($all->pluck('agency_id')->map(fn (mixed $id): int => (int) $id)->all());
        $names = $this->directory->names($ids);
        $steps = $this->steps($ids);
        $days = PilotDay::query()->whereIn('agency_id', $ids)->where('day', '>', CarbonImmutable::parse(self::today())->subDays(14))->get()->groupBy('agency_id');

        return array_values($all->map(function (stdClass $one) use ($names, $steps, $days): array {
            $id = (int) $one->agency_id;
            $mine = $days->get($id, collect());

            return [
                'id' => $id, 'name' => $names[$id] ?? 'Agency', 'from' => (string) $one->starts_on, 'days' => max(0, (int) CarbonImmutable::parse((string) $one->starts_on)->diffInDays(CarbonImmutable::parse(self::today()))), 'agreedAt' => $one->agreed_at === null ? null : CarbonImmutable::parse($one->agreed_at)->toDateString(),
                'mood' => $mine->isEmpty() ? null : round((float) $mine->avg('mood'), 1), 'bad' => $mine->where('mood', 1)->whereNull('answered_at')->count(), 'steps' => array_map(fn (array $step): array => ['label' => $step['label'], 'at' => $step['days'][$id] ?? null], $steps),
                'moods' => array_map(function (int $ago) use ($mine): array {
                    $at = CarbonImmutable::parse(self::today())->subDays($ago)->toDateString();
                    $that = $mine->filter(fn (PilotDay $day): bool => $day->day->toDateString() === $at);

                    return ['at' => $at, 'mood' => $that->isEmpty() ? null : (int) $that->min('mood')];
                }, range(13, 0)),
            ];
        })->all());
    }

    /**
     * How far each one is: joined, homes come, first home live, first lead.
     *
     * @param  list<int>  $ids
     * @return list<array{label: string, days: array<int, string>}>
     */
    public function steps(array $ids): array
    {
        $steps = [];

        foreach ($this->modules->all() as $module) {
            $source = $module->region() === null ? null : $this->container->make($module->region());

            if ($source instanceof ProvidesRegion && $source->heading() !== null) {
                $steps[$source->heading()] = $ids === [] ? [] : array_map(fn (mixed $at): string => CarbonImmutable::parse((string) $at)->toDateString(), $source->agencies(new Area('', '', [], ['agencies' => 0, 'homes' => 0, 'buyers' => 0, 'adverts' => 0]), $ids));
            }
        }

        $order = ['Joined', 'CRM sends homes', 'First home live', 'First lead'];

        return array_map(fn (string $label): array => ['label' => $label, 'days' => $steps[$label] ?? []], $order);
    }
}
