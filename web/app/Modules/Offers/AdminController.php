<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: every round, and offers that a person must look at. */
final class AdminController
{
    public function __construct(private readonly OpenTimes $homes) {}

    public function index(OnPage $page): Response
    {
        $rounds = Round::query()->with('offers.versions')->latest('id')->limit(100)->get();
        $flagged = Offer::query()->with(['round', 'versions'])->whereNotNull('flag')->whereNull('cleared_at')->orderBy('id')->limit(100)->get();
        $address = fn (int $id): string => $this->homes->home($id)->fullAddress ?? 'A home';

        return Inertia::render('offers/admin', [
            'ready' => $page->isOpen(), 'flagged' => $flagged->map(fn (Offer $one): array => ['id' => $one->id, 'round' => $one->round_id, 'address' => $address($one->round->listing_id), 'name' => $one->name(), 'price' => $one->now()->price, 'flag' => $one->flag, 'at' => $one->created_at->toIso8601String()]),
            'numbers' => ['open' => Round::query()->where('status', 'open')->count(), 'offers' => Offer::query()->where('created_at', '>=', now()->subDays(30))->count(), 'agreed' => Round::query()->where('chosen_at', '>=', now()->subDays(30))->count(), 'signed' => Round::query()->where(['status' => 'done'])->where('closed_at', '>=', now()->subDays(30))->count()],
            'rounds' => $rounds->map(fn (Round $one): array => ['id' => $one->id, 'address' => $address($one->listing_id), 'stage' => $one->stage(), 'endsAt' => $one->ends_at->toIso8601String(), 'count' => $one->offers->count(), 'best' => $one->offers->max(fn (Offer $offer): int => $offer->now()->price)]),
            'weeks' => $this->weeks(), 'states' => State::query()->get()->sortBy(fn (State $one): int => (int) array_search($one->state, ['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'ACT', 'NT'], true))->map(fn (State $one): array => ['state' => $one->state, 'open' => $one->is_open, 'best' => $one->may_show_best, 'note' => $one->note])->values(),
        ]);
    }

    public function check(#[CurrentUser] User $user, Request $request, Deal $deal, int $offer): RedirectResponse
    {
        $input = $request->validate(['ok' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $deal->clear(Offer::query()->with(['round', 'versions'])->findOrFail($offer), $user, (bool) $input['ok'], $input['reason']);

        return back()->with('message', $input['ok'] ? 'Saved. The offer counts now.' : 'Saved. The offer is out.');
    }

    public function state(Request $request, Audit $audit, string $state): RedirectResponse
    {
        $input = $request->validate(['open' => ['required', 'boolean'], 'best' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);
        $one = State::query()->findOrFail($state);
        $before = $one->only(['is_open', 'may_show_best', 'note']);
        $one->update(['is_open' => $input['open'], 'may_show_best' => $input['best'], 'note' => $input['note'] ?? null]);
        $audit->record('offers.state', "offers:{$state}", $before, $one->only(['is_open', 'may_show_best', 'note']));

        return back()->with('message', 'Saved. Homes that take offers now keep their rules.');
    }

    public function record(#[CurrentUser] User $user, Record $record, Audit $audit, int $id): HttpResponse
    {
        $round = Round::query()->findOrFail($id);
        $audit->record('offers.record-read', "offers:{$id}");

        return $record->pdf($round, $this->homes->home($round->listing_id) ?? abort(404));
    }

    /** @return list<array{at: string, total: int}> */
    private function weeks(): array
    {
        $found = Offer::query()->toBase()->where('created_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        return array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => (int) ($found[$week] ?? 0)], range(7, 0));
    }
}
