<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Anyone can say that a home on the site is not right. SRE looks, and can take it off at once. */
final class ReportsController
{
    public const WHY = ['fake' => 'It is not a real home, or not theirs to sell', 'wrong' => 'The price or the facts are wrong', 'gone' => 'It is sold or rented already', 'unfair' => 'It treats people unfairly', 'photos' => 'The photos are not of this home', 'other' => 'Something else'];

    public function store(#[CurrentUser] ?User $user, Request $request, PublicHomes $homes, int $id): JsonResponse
    {
        abort_if($homes->find($id) === null, 404);
        $input = $request->validate(['why' => ['required', Rule::in(array_keys(self::WHY))], 'words' => ['nullable', 'string', 'max:1000']], ['why.required' => 'Choose what is wrong.']);

        // People never see this box. A program that fills in every box does. One person is one report.
        if (blank($request->input('company_url')) && ($user === null || DB::table('listing_reports')->where(['listing_id' => $id, 'user_id' => $user->id])->whereNull('decided_at')->doesntExist())) {
            DB::table('listing_reports')->insert(['listing_id' => $id, 'user_id' => $user?->id, 'why' => $input['why'], 'words' => $input['words'] ?? null, 'created_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    public function index(): Response
    {
        $rows = DB::table('listing_reports')->leftJoin('users', 'users.id', '=', 'user_id')->whereNull('decided_at')->orderBy('listing_reports.id')->limit(300)->get(['listing_reports.*', 'users.name'])->groupBy('listing_id');
        $homes = Listing::query()->with('agent:id,name')->whereKey($rows->keys())->orWhereNotNull('held_at')->latest('held_at')->limit(300)->get()->keyBy('id');
        $card = fn (Listing $one): array => ['id' => $one->id, 'address' => $one->address(), 'price' => $one->priceLabel(), 'agent' => $one->agent->name ?? $one->crm_agent['name'] ?? null, 'fromCrm' => $one->fromCrm(), 'isShown' => $one->isShown(), 'heldAt' => $one->held_at?->toIso8601String(), 'why' => $one->held_why];

        return Inertia::render('listings/reports', [
            'homes' => $rows->filter(fn (Collection $all, int $id): bool => $homes->has($id))->map(fn (Collection $all, int $id): array => [...$card($homes->get($id) ?? abort(404)), 'reports' => $all->map(fn (stdClass $one): array => ['id' => $one->id, 'why' => self::WHY[$one->why] ?? $one->why, 'words' => $one->words, 'who' => $one->name, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String()])->values()])->values(),
            'held' => $homes->whereNotNull('held_at')->map($card)->values(),
        ]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Listings $listings, Audit $audit, Notifier $notifier, AgencyDirectory $directory, int $id): RedirectResponse
    {
        $input = $request->validate(['do' => ['required', Rule::in(['fine', 'hold', 'show'])], 'reason' => ['nullable', Rule::requiredIf($request->input('do') === 'hold'), 'string', 'min:5', 'max:300']], ['reason.required' => 'Say why. The agent reads this.']);

        $home = DB::transaction(function () use ($id, $input, $user, $listings, $audit): Listing {
            $home = Listing::query()->lockForUpdate()->whereKey($id)->firstOrFail();

            if ($input['do'] !== 'show') {
                DB::table('listing_reports')->where('listing_id', $id)->whereNull('decided_at')->update(['decision' => $input['do'] === 'hold' ? 'held' : 'fine', 'decided_by' => $user->id, 'decided_at' => now()]);
            }

            if ($input['do'] !== 'fine') {
                $home->forceFill(['held_at' => $input['do'] === 'hold' ? now() : null, 'held_why' => $input['do'] === 'hold' ? $input['reason'] : null])->save();
                $listings->touched($home, ['held_at']);
            }

            $audit->record(['fine' => 'listing.report-fine', 'hold' => 'listing.held', 'show' => 'listing.shown'][$input['do']], "listing:{$id}", after: ['address' => $home->address()], reason: $input['reason'] ?? null);

            return $home;
        });

        if ($input['do'] !== 'fine') {
            $isHeld = $input['do'] === 'hold';

            foreach (User::query()->whereKey(array_unique(array_filter([$home->agent_id, $home->agency_id === null ? null : $directory->owner($home->agency_id)])))->get() as $person) {
                $notifier->tell($person, new Alert(AlertKind::Home, "held.{$id}.".now()->timestamp, $isHeld ? "We took {$home->address()} off the site" : "{$home->address()} is on the site again", $isHeld ? "{$input['reason']} Put it right, then ask us to look again." : 'People can see it.', "/listings/{$id}"));
            }
        }

        return back()->with('message', ['fine' => 'Kept as it is.', 'hold' => 'It is off the site. We told the agent why.', 'show' => 'It is on the site again.'][$input['do']]);
    }
}
