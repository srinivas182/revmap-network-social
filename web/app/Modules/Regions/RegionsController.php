<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Models\User;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Platform\Audit\Audit;
use App\Platform\Regions\Step;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class RegionsController
{
    public function index(Progress $progress, Settings $settings): Response
    {
        return Inertia::render('regions/index', [
            'regions' => Region::query()->orderByRaw('opened_at is not null')->orderBy('opens_on')->orderBy('name')->get()->map(fn (Region $one): array => [...$this->line($one), ...$progress->sum($one)]),
            'waiting' => $this->waiting(),
            'goals' => array_map(fn (string $key): int => (int) $settings->get("regions.{$key}"), ['agencies' => 'agencies', 'homes' => 'homes', 'buyers' => 'buyers', 'adverts' => 'adverts']),
        ]);
    }

    public function show(int $id, Progress $progress, PlaceFinder $places): Response
    {
        $region = Region::query()->findOrFail($id);
        $suburbs = $places->inPostcodes($region->postcodes);
        $names = User::query()->whereIn('id', array_column($region->ticks, 'by'))->pluck('name', 'id');

        return Inertia::render('regions/show', [
            'region' => [...$this->line($region), ...$progress->sum($region)],
            'counted' => array_map(fn (Step $one): array => $one->toArray(), $progress->counted($region)),
            'ticked' => array_map(fn (string $key, array $one): array => [
                'key' => $key, 'label' => $one[0], 'words' => $one[1], 'must' => $one[2], 'href' => $one[3],
                'at' => $region->ticks[$key]['at'] ?? null, 'by' => isset($region->ticks[$key]) ? ($names[$region->ticks[$key]['by']] ?? null) : null,
            ], array_keys(Playbook::STEPS), Playbook::STEPS),
            // The suburbs of each postcode, so nobody opens the form to look them up.
            'places' => array_map(fn (string $code): array => ['postcode' => $code, 'suburbs' => array_values(array_unique($suburbs[$code] ?? []))], $region->postcodes),
            'agencies' => $progress->agencies($region), 'waiting' => Waiting::in($region)->count(),
        ]);
    }

    public function store(Request $request, Audit $audit): RedirectResponse
    {
        $region = Region::query()->create($this->check($request, null));
        $audit->record('region.added', $region->name);

        return redirect("/admin/regions/{$region->id}")->with('message', "{$region->name} is added. These are its steps.");
    }

    public function update(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $region = Region::query()->findOrFail($id);
        $region->update($this->check($request, $region));
        $audit->record('region.changed', $region->name);

        return back()->with('message', 'Saved.');
    }

    public function tick(Request $request, Audit $audit, int $id, string $key): RedirectResponse
    {
        abort_unless(isset(Playbook::STEPS[$key]), 404);
        $done = $request->boolean('done');

        DB::transaction(function () use ($request, $id, $key, $done): void {
            $region = Region::query()->lockForUpdate()->findOrFail($id);
            $ticks = $region->ticks;
            unset($ticks[$key]);
            $done && $ticks[$key] = ['at' => now()->toIso8601String(), 'by' => (int) $request->user()?->getAuthIdentifier()];
            $region->update(['ticks' => $ticks]);
        });
        $audit->record($done ? 'region.step-done' : 'region.step-open', "{$id}/{$key}");

        return back();
    }

    /** With steps still open it asks why, and keeps the answer. */
    public function open(Request $request, Audit $audit, Progress $progress, int $id): RedirectResponse
    {
        $region = Region::query()->findOrFail($id);
        abort_if($region->opened_at !== null, 409);
        $must = $progress->sum($region)['must'];
        $reason = $request->validate(['reason' => [$must > 0 ? 'required' : 'nullable', 'string', 'max:300']], ['reason.required' => 'Some needed steps are open. Say why it opens now.'])['reason'] ?? null;
        $region->update(['opened_at' => now()]);
        $audit->record('region.opened', $region->name, null, ['open_steps' => $must], is_string($reason) ? $reason : null);

        $waiting = Waiting::in($region)->count();

        return back()->with('message', "{$region->name} is open.".($waiting > 0 ? ' '.number_format($waiting).' people who waited hear of it in the next hours.' : ''));
    }

    /** @return array{name: string, state: string, postcodes: list<string>, goals: array<string, int>, opens_on: string|null} */
    private function check(Request $request, ?Region $region): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('regions', 'name')->ignore($region)], 'state' => ['required', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcodes' => ['required', 'string', 'max:2000'], 'opens_on' => ['nullable', 'date'],
            'agencies' => ['required', 'integer', 'min:1', 'max:500'], 'homes' => ['required', 'integer', 'min:1', 'max:10000'], 'buyers' => ['required', 'integer', 'min:1', 'max:10000'], 'adverts' => ['required', 'integer', 'min:1', 'max:500'],
        ], ['name.unique' => 'There is already a region with this name.']);
        $postcodes = $this->postcodes((string) $data['postcodes']);

        if ($postcodes === []) {
            throw ValidationException::withMessages(['postcodes' => 'Write postcodes, such as 3211-3228, 3230.']);
        }

        return ['name' => (string) $data['name'], 'state' => (string) $data['state'], 'postcodes' => $postcodes, 'goals' => ['agencies' => (int) $data['agencies'], 'homes' => (int) $data['homes'], 'buyers' => (int) $data['buyers'], 'adverts' => (int) $data['adverts']], 'opens_on' => isset($data['opens_on']) ? (string) $data['opens_on'] : null];
    }

    /** @return list<string> "3211-3214, 3220" as single ones, 300 at the most */
    private function postcodes(string $typed): array
    {
        preg_match_all('/\b(\d{4})(?:\s*(?:-|to)\s*(\d{4}))?\b/', $typed, $found, PREG_SET_ORDER);
        $all = [];

        foreach ($found as $one) {
            $last = isset($one[2]) ? (int) $one[2] : (int) $one[1];
            array_push($all, ...($last < (int) $one[1] || $last - (int) $one[1] > 300 ? [] : range((int) $one[1], $last)));
        }

        $all = array_values(array_unique($all));
        sort($all);

        return array_map(fn (int $one): string => str_pad((string) $one, 4, '0', STR_PAD_LEFT), array_slice($all, 0, 300));
    }

    /** @return array<string, mixed> */
    private function line(Region $one): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'state' => $one->state, 'postcodes' => $one->postcodes, 'goals' => $one->goals, 'opensOn' => $one->opens_on?->toDateString(), 'openedAt' => $one->opened_at?->toIso8601String()];
    }

    /** @return array{total: int, week: int, what: array<string, int>, suburbs: list<array{label: string, value: int}>} where people want us next */
    private function waiting(): array
    {
        $all = fn () => DB::table('region_waiting')->whereNull('told_at');
        $what = $all()->selectRaw('what, count(*) as total')->groupBy('what')->pluck('total', 'what');

        return ['total' => $all()->count(), 'week' => $all()->where('created_at', '>', now()->subDays(7))->count(), 'what' => array_map(fn (string $key): int => (int) ($what[$key] ?? 0), array_combine(array_keys(Waiting::WHAT), array_keys(Waiting::WHAT))), 'suburbs' => array_values($all()->selectRaw('suburb, state, count(*) as total')->groupBy('suburb', 'state')->orderByDesc('total')->limit(10)->get()->map(fn (stdClass $one): array => ['label' => "{$one->suburb}, {$one->state}", 'value' => (int) $one->total])->all())];
    }
}
