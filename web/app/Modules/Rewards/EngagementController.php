<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use App\Platform\Support\Sheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The engagement report of a home. The agent sees member codes, and HQ sees names. */
final readonly class EngagementController
{
    public function __construct(private Engagement $engagement, private OpenTimes $homes, private CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $isHq = $this->isHq();
        $words = trim((string) $request->query('q', ''));
        $mine = $isHq ? null : array_keys($this->homes->homes($user, $this->current->get()));
        $busy = DB::table('share_steps')->when($mine !== null, fn ($query) => $query->whereIn('listing_id', $mine ?? []))->selectRaw('listing_id, count(distinct person) as people, max(created_at) as at')->groupBy('listing_id')->orderByDesc('at')->limit(200)->get();
        $rows = [];

        foreach ($busy as $one) {
            $home = $this->homes->home((int) $one->listing_id);

            if ($home !== null && ($words === '' || str_contains(mb_strtolower("{$home->fullAddress} {$home->id}"), mb_strtolower($words)))) {
                $rows[] = ['id' => $home->id, 'address' => $home->fullAddress, 'people' => (int) $one->people, 'at' => (string) $one->at];
            }
        }

        return Inertia::render('rewards/engagement-list', ['homes' => array_slice($rows, 0, 60), 'words' => $words]);
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        [$home, $isHq] = $this->mine($user, $id);

        return Inertia::render('rewards/engagement', ['home' => ['id' => $home->id, 'address' => $home->fullAddress, 'price' => $home->price, 'link' => $home->link], 'report' => $this->engagement->of($id, $home->agencyId, $isHq), 'tiers' => (object) Activities::TIERS, 'isHq' => $isHq]);
    }

    public function file(#[CurrentUser] User $user, int $id): StreamedResponse
    {
        [$home, $isHq] = $this->mine($user, $id);
        $report = $this->engagement->of($id, $home->agencyId, $isHq);
        $rows = [['Home', $home->fullAddress], ['Bonus now, dollars', $report['bonus'] / 100], []];
        $rows[] = ['Place', 'Member', 'Points', 'Share in percent', $report['top'] >= Terms::EVERYONE ? 'Earns' : 'In the best '.$report['top'], 'Dollars', 'Step', 'Date', 'Days ago', 'Points of the step', 'Counts now', 'Score'];

        foreach ($report['rows'] as $one) {
            foreach ($one['steps'] as $step) {
                $rows[] = [$one['place'], $one['name'] ?? $one['code'], $one['score'], $one['share'], $one['in'] ? 'yes' : 'no', $one['cents'] / 100, $step['step'], substr($step['at'], 0, 10), $step['days'], $step['points'], $step['factor'], $step['score']];
            }
        }

        $rows = [...$rows, [], ['No.', 'Activity', 'Group', 'Tier', 'Points', 'Can bring money', 'Times on this home']];

        foreach ($report['activities'] as $one) {
            $rows[] = [$one['no'], $one['words'], $one['group'], $one['tier'], $one['points'], $one['paid'] ? 'yes' : 'no', $one['times'] ?? ''];
        }

        return Sheet::download("sre-engagement-{$id}.csv", ['Engagement report', now('Australia/Melbourne')->format('j M Y, g:i a')], $rows);
    }

    private function isHq(): bool
    {
        $role = $this->current->get();

        return $role !== null && $role->role === Role::Admin && $role->can(StaffArea::Money);
    }

    /** @return array{VisitHome, bool} */
    private function mine(User $user, int $id): array
    {
        $isHq = $this->isHq();
        abort_unless($isHq || $this->homes->mayRun($user, $this->current->get(), $id), 404);

        return [$this->homes->home($id) ?? abort(404), $isHq];
    }
}
