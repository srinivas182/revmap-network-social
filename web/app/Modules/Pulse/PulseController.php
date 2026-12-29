<?php

declare(strict_types=1);

namespace App\Modules\Pulse;

use App\Models\User;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Roles\CurrentRole;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** @phpstan-import-type Report from Pulse */
final readonly class PulseController
{
    public const SPANS = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last year'];

    public function __construct(private Pulse $pulse, private Beat $beat, private OpenTimes $homes, private PublicHomes $public, private HomeOwners $owners, private CurrentRole $current) {}

    /** The people who sell the home, and programs that read the site, do not count. */
    public function beat(#[CurrentUser] ?User $user, Request $request, int $home): HttpResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(array_keys(Beat::KINDS))], 'way' => ['nullable', Rule::in(array_keys(Beat::WAYS))]]);
        $isBot = preg_match('/bot|crawl|spider|slurp|preview|curl|wget|python|headless|monitor/i', (string) $request->userAgent()) === 1;

        if (! $isBot && $this->public->find($home) !== null && ($user === null || ! ($user->is_staff || $this->owners->sells($user->id, $home) || $this->homes->mayRun($user, $this->current->get(), $home)))) {
            $this->beat->count($home, $user?->id, $input['kind'], $input['kind'] === 'share' ? ($input['way'] ?? 'link') : '', $this->homes->home($home)->zone ?? 'Australia/Melbourne');
        }

        return response()->noContent();
    }

    /** All homes of this agent or agency, the busiest first. */
    public function index(#[CurrentUser] User $user, HomeViews $views, LeadFacts $leads): Response
    {
        $homes = array_slice($this->homes->homes($user, $this->current->get()), 0, 200, true);
        $from = CarbonImmutable::today()->subDays(29);
        $to = CarbonImmutable::today();
        $did = DB::table('home_pulses')->whereIn('listing_id', array_keys($homes))->whereBetween('day', [$from->toDateString(), $to->toDateString()])->selectRaw("listing_id, coalesce(sum(times) filter (where kind <> 'view'), 0) as total, count(distinct user_id) as members")->groupBy('listing_id')->get()->keyBy('listing_id');
        $rows = [];

        foreach ($homes as $id => $address) {
            $seen = $views->between($id, $from, $to);
            $rows[] = ['id' => $id, 'address' => $address, 'views' => $seen['views'], 'people' => $seen['people'], 'acts' => (int) ($did[$id]->total ?? 0), 'members' => (int) ($did[$id]->members ?? 0), 'asks' => count($leads->people($id, $from, $to->endOfDay()))];
        }

        usort($rows, fn (array $a, array $b): int => [$b['asks'], $b['acts'], $b['views']] <=> [$a['asks'], $a['acts'], $a['views']]);

        return Inertia::render('pulse/index', ['homes' => $rows]);
    }

    public function show(#[CurrentUser] User $user, Request $request, int $home): Response
    {
        [$one, $sees] = $this->mine($user, $home);
        [$from, $to, $span] = $this->days($request);
        $report = $this->pulse->of($home, $from, $to);

        return Inertia::render('pulse/show', [
            'home' => ['id' => $one->id, 'address' => $one->fullAddress, 'price' => $one->price, 'link' => $one->link, 'photo' => $this->public->find($home)->card['photos'][0] ?? null],
            'report' => $sees ? $report : [...$report, 'members' => []], 'seesMembers' => $sees, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'span' => $span, 'spans' => self::SPANS,
            'points' => $this->points(), 'again' => Pulse::AGAIN, 'hot' => Pulse::HOT, 'warm' => Pulse::WARM,
        ]);
    }

    public function file(#[CurrentUser] User $user, Request $request, int $home, string $kind): AnyResponse
    {
        [$one, $sees] = $this->mine($user, $home);
        [$from, $to] = $this->days($request);
        $report = $this->pulse->of($home, $from, $to);
        $days = $from->format('j M Y').' to '.$to->format('j M Y');
        $counts = $this->counts($report['counts']);
        $members = $sees ? array_map(fn (array $member): array => [$member['code'], $member['level'], $member['points'], $member['days'], CarbonImmutable::parse($member['last'])->format('j M Y'), implode(', ', array_map(fn (array $did): string => $did['times'] > 1 ? "{$did['label']} ({$did['times']})" : $did['label'], $member['did']))], $report['members']) : [];
        $head = ['Member', 'Level', 'Points', 'Days', 'Last seen', 'What they did'];
        $name = "sre-property-pulse-{$home}";

        if ($kind === 'csv') {
            return Sheet::download("{$name}.csv", ['What', 'Number'], [['Home', $one->fullAddress], ['Days', $days], ...$counts, ['', ''], ['Day', 'Opened', 'Did something', 'Enquiries'], ...array_map(fn (array $day): array => [$day['at'], $day['views'], $day['acts'], $day['asks']], $report['days']), ['', ''], ...($sees ? [$head, ...$members] : [])]);
        }

        if ($kind === 'xlsx') {
            return response(Book::make(['At a glance' => [['What', 'Number'], ['Home', $one->fullAddress], ['Days', $days], ...$counts], 'By day' => [['Day', 'Opened', 'Did something', 'Enquiries'], ...array_map(fn (array $day): array => [$day['at'], $day['views'], $day['acts'], $day['asks']], $report['days'])], 'Shares' => [['Way', 'Times'], ...array_map(fn (array $way): array => [$way['label'], $way['value']], $report['ways'])], ...($sees ? ['Members' => [$head, ...$members]] : [])]), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\"", 'Cache-Control' => 'private, no-store']);
        }

        return $this->pdf($name, $user, $one, $days, $counts, $report, $members, $head);
    }

    /**
     * @param  list<array{string, int}>  $counts
     * @param  Report  $report
     * @param  list<list<string|int>>  $members
     * @param  list<string>  $head
     */
    private function pdf(string $name, User $user, VisitHome $one, string $days, array $counts, array $report, array $members, array $head): HttpResponse
    {
        $logo = public_path('brand/email-logo.png');
        $busy = array_values(array_filter($report['days'], fn (array $day): bool => $day['views'] + $day['acts'] + $day['asks'] > 0));
        $sheet = [
            'title' => 'Property pulse', 'under' => "{$one->fullAddress}. {$days}", 'day' => today()->toDateString(), 'by' => ['name' => $user->name],
            'numbers' => array_map(fn (array $count): array => ['label' => $count[0], 'value' => number_format($count[1]), 'note' => ''], array_slice($counts, 0, 9)),
            'parts' => array_values(array_filter([
                $busy === [] ? null : ['type' => 'bars', 'title' => 'Page opened, by day', 'labels' => array_map(fn (array $day): string => CarbonImmutable::parse($day['at'])->format('j M'), array_slice($busy, -31)), 'values' => array_column(array_slice($busy, -31), 'views')],
                $report['ways'] === [] ? null : ['type' => 'bars', 'title' => 'How it was shared', 'labels' => array_column($report['ways'], 'label'), 'values' => array_column($report['ways'], 'value')],
                ['type' => 'table', 'title' => 'Everything that was counted', 'head' => ['What', 'Number'], 'rows' => array_map(fn (array $count): array => [$count[0], number_format($count[1])], $counts)],
                $members === [] ? null : ['type' => 'table', 'title' => 'Members, by how serious they seem', 'head' => $head, 'rows' => array_slice($members, 0, 50)],
            ])),
            'notes' => ['Members are shown with a code, never with a name. The points are a plain sum of what someone did, and not a promise that they buy.', 'For the people who sell this home. Please do not publish it.'],
        ];
        $pdf = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [resource_path('views')]]));
        $pdf->setPaper('A4');
        $pdf->loadHtml(View::make('paper.report', ['sheet' => $sheet, 'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null])->render());
        $pdf->render();

        return response((string) $pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$name}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{string, int}>
     */
    private function counts(array $counts): array
    {
        $labels = ['views' => 'Page opened', 'people' => 'People', 'asks' => 'Enquiries', 'visits' => 'Asked for an inspection', 'saves' => 'Saved', 'shares' => 'Shared', 'brought' => 'People who came through a shared link', 'photos' => 'Photos opened', 'plan' => 'Floor plan', 'video' => 'Video played', 'tour' => '3D tour', 'map' => 'Map', 'times' => 'Inspection times', 'papers' => 'Documents', 'cost' => 'Cost to buy', 'calls' => 'Pressed Call'];

        return array_map(fn (string $key): array => [$labels[$key], $counts[$key]], array_keys($labels));
    }

    /** @return list<array{label: string, points: int}> */
    private function points(): array
    {
        $labels = [...Beat::KINDS, 'asked' => 'Sent an enquiry', 'visit' => 'Booked an inspection', 'offer' => 'Made an offer'];

        return array_map(fn (string $kind): array => ['label' => $labels[$kind], 'points' => Pulse::POINTS[$kind]], array_reverse(array_keys(Pulse::POINTS)));
    }

    /** @return array{VisitHome, bool} the home, and whether this person reads about single members */
    private function mine(User $user, int $home): array
    {
        $runs = $this->homes->mayRun($user, $this->current->get(), $home);
        abort_unless($runs || $user->is_staff || $this->owners->sells($user->id, $home), 404);
        $one = $this->homes->home($home) ?? abort(404);

        return [$one, $runs || $user->is_staff || $one->agentId === null];
    }

    /** @return array{CarbonImmutable, CarbonImmutable, int|null} */
    private function days(Request $request): array
    {
        $input = $request->validate(['span' => ['nullable', 'integer', Rule::in(array_keys(self::SPANS))], 'from' => ['nullable', 'date_format:Y-m-d', 'after:'.today()->subYear()->subDay()->toDateString()], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today']], ['to.after_or_equal' => 'The last day comes after the first.', 'to.before_or_equal' => 'Choose a day until today.', 'from.after' => 'We keep this for one year.']);

        if (isset($input['from'], $input['to'])) {
            return [CarbonImmutable::parse($input['from'])->startOfDay(), CarbonImmutable::parse($input['to'])->startOfDay(), null];
        }

        $span = (int) ($input['span'] ?? 30);

        return [CarbonImmutable::today()->subDays($span - 1), CarbonImmutable::today(), $span];
    }
}
