<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Roles\CurrentRole;
use App\Platform\Support\PhoneNumber;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The campaign, step by step before buyers can offer. Each one is kept, so an agent can go on tomorrow or on the phone. */
final readonly class SetupController
{
    private const STATES = ['open', 'agreed'];

    public function __construct(private View $view, private OpenTimes $homes, private CurrentRole $current, private OnPage $page, private AgencyDirectory $directory, private Plans $plans) {}

    public function show(#[CurrentUser] User $user, PublicHomes $public, Request $request, int $home): Response|RedirectResponse
    {
        $one = $this->home($user, $home);
        $running = Round::query()->where('listing_id', $home)->whereIn('status', self::STATES)->value('id');

        if ($running !== null) {
            return redirect("/offers/{$running}");
        }

        $plan = Plan::query()->where('listing_id', $home)->first();
        $state = State::ofAddress($one->fullAddress);

        return Inertia::render('offers/setup', [
            'home' => ['id' => $one->id, 'address' => $one->fullAddress, 'price' => $one->price, 'link' => $one->link, 'zone' => $one->zone, 'host' => $one->host, 'photo' => $public->find($home)->card['photos'][0] ?? null],
            'data' => $plan?->data, 'savedAt' => $plan?->updated_at->toIso8601String(), 'now' => now()->toIso8601String(), 'mayShowBest' => $state->may_show_best ?? false, 'isClosedHere' => $state !== null && ! $state->is_open ? $state->state : null,
            'atEnd' => $request->boolean('plan'), 'plans' => $this->plans->for($home), 'pass' => $this->plans->now($home), 'sees' => Options::SEES, 'labels' => Options::LABELS,
            'agents' => $this->agents($one), 'team' => (object) $this->team($one), 'conditions' => Round::CONDITIONS, 'late' => Rules::late(),
        ]);
    }

    /** Kept after each step, whatever is still missing. */
    public function save(#[CurrentUser] User $user, Request $request, int $home): RedirectResponse
    {
        $one = $this->home($user, $home);
        $data = $request->validate(self::rules(array_keys($this->team($one)), isWhole: false), ['legal.email.email' => 'Type a full email address, such as name@example.com.']);
        Plan::query()->updateOrCreate(['listing_id' => $home], ['user_id' => $user->id, 'data' => $data]);

        return back();
    }

    /** A plan for this home: a free one runs at once, the others go to the payment page. */
    public function plan(#[CurrentUser] User $user, Request $request, int $home): HttpResponse
    {
        $one = $this->home($user, $home);
        $pay = $this->plans->choose($user, $this->current->get(), $home, $one->fullAddress, (int) $request->validate(['plan' => ['required', 'integer']], ['plan.required' => 'Choose a plan.'])['plan']);

        return $pay === null ? back()->with('message', 'Your plan runs. Now open the offers.') : Inertia::location($pay);
    }

    public function drop(#[CurrentUser] User $user, int $home): RedirectResponse
    {
        $this->home($user, $home);
        Plan::query()->where('listing_id', $home)->delete();

        return redirect('/offers')->with('message', 'The draft is gone.');
    }

    /**
     * @param  list<int>  $team
     * @return array<string, list<mixed>>
     */
    public static function rules(array $team, bool $isWhole): array
    {
        $must = $isWhole ? 'required' : 'nullable';

        return [
            'method' => [$isWhole ? 'nullable' : 'sometimes', Rule::in(array_keys(Round::METHODS))], 'type' => ['nullable', Rule::in(array_keys(Round::TYPES))],
            'helpers' => ['nullable', 'array', 'max:3'], 'helpers.*' => ['integer', 'distinct', Rule::in($team)],
            'legal' => ['nullable', 'array:firm,name,email,phone,address,reference'], 'legal.firm' => ['nullable', 'string', 'max:120'], 'legal.name' => ['nullable', 'string', 'max:80'], 'legal.email' => ['nullable', 'email:rfc,filter', 'max:190'], 'legal.phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'legal.address' => ['nullable', 'string', 'max:200'], 'legal.reference' => ['nullable', 'string', 'max:80'],
            'startDay' => ['nullable', 'date_format:Y-m-d'], 'startTime' => ['nullable', 'date_format:H:i', 'required_with:startDay'], 'clock' => ['nullable', 'boolean'], 'tells' => ['nullable', 'boolean'],
            // A duration, a number of buyers, or no countdown takes the place of a day.
            'day' => [$isWhole && blank(request()->input('options.run')) && blank(request()->input('options.starts')) && ! request()->boolean('options.endless') ? 'required' : 'nullable', 'date_format:Y-m-d'], 'time' => [$must, 'date_format:H:i'], 'late' => [$must, 'boolean'], 'early' => [$must, 'boolean'], 'shows' => [$must, Rule::in(['none', 'count', 'best'])], 'id' => [$must, 'boolean'],
            'deposit' => [$must, 'integer', 'min:0', 'max:20'], 'days' => [$must, 'integer', 'min:7', 'max:365'], 'conditions' => ['nullable', 'array'], 'conditions.*' => [Rule::in(array_keys(Round::CONDITIONS))], 'note' => ['nullable', 'string', 'max:300'],
            ...Options::rules(),
        ];
    }

    /** @return array<int, string> the office of the agency, who can help. The agents of the home look after it already. */
    public function team(VisitHome $home): array
    {
        return $home->agencyId === null ? [] : array_diff_key($this->directory->everyone($home->agencyId), $this->directory->team($home->agencyId), [(int) $home->agentId => true]);
    }

    /** @return list<string> the agents of the home, the primary one first */
    public function agents(VisitHome $home): array
    {
        $names = User::query()->whereKey(array_filter([$home->agentId, ...$home->withAgents]))->pluck('name', 'id');

        return array_values(array_filter(array_map(fn (?int $id): ?string => $names[(int) $id] ?? null, [$home->agentId, ...$home->withAgents])));
    }

    private function home(User $user, int $home): VisitHome
    {
        abort_unless($this->page->isOpen($user) && $this->view->isHost($user, $this->current->get(), $home), 404);
        $one = $this->homes->home($home) ?? abort(404);
        abort_if($one->isRental || ! $one->isOpen, 404);

        return $one;
    }
}
