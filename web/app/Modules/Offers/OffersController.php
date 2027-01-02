<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Listings\Contracts\EarlyDoor;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\People\Contracts\HomeAddress;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One address for each round. The buyer, the agent and the seller each see their own side of it. */
final class OffersController
{
    public function __construct(private readonly Deal $deal, private readonly View $view, private readonly OpenTimes $homes, private readonly CurrentRole $current, private readonly OnPage $page, private readonly Plans $plans, private readonly ChoiceCode $code) {}

    public function index(#[CurrentUser] User $user, HomeOwners $owners): Response
    {
        $sells = in_array($this->current->get()?->role, [Role::Agent, Role::Agency, Role::Staff, Role::Seller], true);
        $mine = Offer::query()->with(['round', 'versions'])->where('user_id', $user->id)->latest('id')->limit(50)->get()->sortByDesc(fn (Offer $one): bool => $one->round->status === 'open')->values();
        $homes = $sells ? $this->homes->sales($user, $this->current->get()) : [];
        $rounds = $sells ? Round::query()->with('offers.versions')->where(fn (Builder $any) => $any->whereIn('listing_id', [...array_keys($homes), ...$owners->homes($user->id)])->orWhere('opened_by', $user->id)->orWhereJsonContains('helpers', $user->id))->orderByRaw("status in ('open', 'agreed') desc")->orderByDesc('ends_at')->limit(100)->get()->filter(fn (Round $one): bool => $this->view->isHost($user, $this->current->get(), $one->listing_id)) : collect();
        $busy = $rounds->whereIn('status', ['open', 'agreed'])->pluck('listing_id')->all();

        return Inertia::render('offers/index', [
            'sells' => $sells, 'open' => $this->page->isOpen($user), 'mayAct' => $this->mayAct(), 'now' => now()->toIso8601String(), 'homes' => $this->mayAct() ? array_filter($homes, fn (int $id): bool => ! in_array($id, $busy, true), ARRAY_FILTER_USE_KEY) : [],
            'best' => array_values(State::query()->where('may_show_best', true)->pluck('state')->all()),
            'plans' => Plan::query()->whereIn('listing_id', array_diff(array_keys($homes), $busy))->latest('updated_at')->get()->map(fn (Plan $one): array => ['home' => $one->listing_id, 'address' => $homes[$one->listing_id], 'at' => $one->updated_at->toIso8601String()]),
            'rounds' => $rounds->map(function (Round $one): array {
                $home = $this->homes->home($one->listing_id);
                $in = $one->offers->filter(fn (Offer $offer): bool => $offer->stands());

                return ['id' => $one->id, 'address' => $home->fullAddress ?? 'A home', 'zone' => $home->zone ?? 'Australia/Melbourne', 'stage' => $one->stage(), 'endsAt' => $one->ends_at->toIso8601String(), 'count' => $in->count(), 'best' => $in->max(fn (Offer $offer): int => $offer->now()->price)];
            })->values(),
            'mine' => $mine->map(function (Offer $one): array {
                $home = $this->homes->home($one->round->listing_id);

                return ['round' => $one->round_id, 'address' => $home->address ?? 'A home', 'zone' => $home->zone ?? 'Australia/Melbourne', 'status' => $one->status, 'stage' => $one->round->stage(), 'price' => $one->now()->price, 'endsAt' => $one->round->ends_at->toIso8601String()];
            }),
        ]);
    }

    public function show(#[CurrentUser] User $user, int $id): Response
    {
        $round = Round::query()->findOrFail($id);
        $home = $this->homes->home($round->listing_id) ?? abort(404);

        if ($this->view->isHost($user, $this->current->get(), $home->id)) {
            return Inertia::render('offers/board', [...$this->view->host($round, $home, $user), 'mayAct' => $this->mayAct(), 'team' => (object) app(SetupController::class)->team($home), 'agents' => app(SetupController::class)->agents($home)]);
        }

        $this->checkKey($user, $round, $home);

        return Inertia::render('offers/make', $this->view->buyer($round, $home, $user));
    }

    public function store(#[CurrentUser] User $user, Request $request, SetupController $setup): RedirectResponse
    {
        abort_unless($this->page->isOpen($user), 404);
        $listing = (int) $request->validate(['home' => ['required', 'integer']], ['home.required' => 'Choose a home.'])['home'];
        abort_unless($this->view->isHost($user, $this->current->get(), $listing), 404);
        $home = $this->homes->home($listing) ?? abort(404);
        $input = $request->validate(SetupController::rules(array_keys($setup->team($home)), isWhole: true), ['day.required' => 'Choose the day.', 'time.required' => 'Choose the time.']);
        $this->plans->isReady($listing) || throw ValidationException::withMessages(['plan' => 'Choose a plan first.']);
        $start = isset($input['startDay']) ? CarbonImmutable::parse("{$input['startDay']} {$input['startTime']}", $home->zone)->utc() : null;
        // When the countdown waits for offers, the day follows from that.
        $run = (int) ($input['options']['run'] ?? 0);
        $end = match (true) {
            isset($input['options']['starts']), (bool) ($input['options']['endless'] ?? false) => CarbonImmutable::now()->addDays(90),
            // "1 week" counts from the start of the campaign, not from the day the draft was written.
            $run > 0 => CarbonImmutable::parse(($start ?? CarbonImmutable::now())->setTimezone($home->zone)->addDays($run)->format('Y-m-d')." {$input['time']}", $home->zone)->utc(),
            default => $this->end($home, $input),
        };

        if ($start !== null && ($start->isPast() || $start->addHour()->gt($end))) {
            throw ValidationException::withMessages(['startDay' => 'It opens after now, and at least one hour before it closes.']);
        }

        $round = $this->deal->open($home, $user, ['method' => $input['method'] ?? 'treaty', 'type' => $input['type'] ?? 'intent', 'starts' => $start, 'helpers' => array_values(array_map(intval(...), $input['helpers'] ?? [])), 'legal' => $input['legal'] ?? null, 'clock' => (bool) ($input['clock'] ?? true), 'tells' => (bool) ($input['tells'] ?? true), 'ends' => $end, 'late' => (bool) $input['late'], 'early' => (bool) $input['early'], 'shows' => $input['shows'], 'id' => (bool) $input['id'], 'terms' => ['deposit' => (int) $input['deposit'], 'days' => (int) $input['days'], 'conditions' => array_values($input['conditions'] ?? []), 'note' => $input['note'] ?? null], 'options' => $input['options'] ?? null]);

        Plan::query()->where('listing_id', $listing)->delete();

        return redirect("/offers/{$round->id}")->with('message', $start === null ? 'Open. Buyers can offer now.' : 'Ready. Buyers see when it opens.');
    }

    /** A buyer sends an offer, or a better one. */
    public function offer(#[CurrentUser] User $user, Request $request, HomeAddress $address, int $id): RedirectResponse
    {
        abort_unless($this->page->isOpen($user), 404);
        $round = Round::query()->findOrFail($id);
        $home = $this->homes->home($round->listing_id) ?? abort(404);
        $this->checkKey($user, $round, $home);
        $agreement = Rules::agreement($home->host);

        // Whoever only says that they are interested gives a price. The rest is as the seller wishes.
        if ($round->type === 'interest') {
            $request->merge(['deposit' => $round->terms['deposit'], 'days' => $round->terms['days'], 'conditions' => []]);
        }

        $input = $request->validate([
            'price' => ['required', 'integer', 'min:1000', 'max:1000000000'], 'deposit' => ['required', 'integer', 'min:0', 'max:100'], 'days' => ['required', 'integer', 'min:7', 'max:365'], 'conditions' => ['array'], 'conditions.*' => [Rule::in(array_keys(Round::CONDITIONS))], 'words' => ['nullable', 'string', 'max:500'],
            ...Answers::legal(false),
            ...Answers::rules($round, false),
            'agree' => ['accepted'], 'agreement' => ['required', Rule::in([$agreement])], 'papers' => ['array', 'max:4'], 'papers.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], ['price.required' => 'Type your price.', 'price.min' => 'Type the whole price, such as 640,000.', 'agree.accepted' => 'Tick the box first.', 'agreement.in' => 'Something changed on this page. Please open it again.', ...Answers::WORDS]);
        $more = $input['more'] ?? null;
        $fixed = isset($more['deposit']['sum']) ? (int) $more['deposit']['sum'] * 100 : null;
        // The answer about the loan is the condition, so the two can never say something different.
        $needs = $more['loan']['needs'] ?? null;
        $said = $needs === null ? $input['conditions'] ?? [] : [...array_diff($input['conditions'] ?? [], ['finance']), ...((bool) $needs ? ['finance'] : [])];
        $conditions = array_values(array_intersect(array_keys(Round::CONDITIONS), $said));
        $this->deal->offer($round->id, $user, ['price' => (int) $input['price'] * 100, 'deposit' => (int) $input['deposit'], 'days' => (int) $input['days'], 'conditions' => $conditions, 'words' => $input['words'] ?? null, 'fixed' => $fixed], $agreement, array_values(array_filter((array) $request->file('papers', []), fn (mixed $one): bool => $one instanceof UploadedFile)), $input['legal'] ?? null, $more);
        // Their own address goes to My profile when nothing stands there, so the next offer has it already.
        foreach (is_array($more['buyers'] ?? null) ? $more['buyers'] : [] as $one) {
            if (is_array($one) && ($one['for'] ?? null) === 'me') {
                $address->learn($user->id, (string) ($one['address'] ?? ''), (string) ($one['suburb'] ?? ''), (string) ($one['state'] ?? ''), (string) ($one['postcode'] ?? ''));
                break;
            }
        }

        return back()->with('message', 'Sent. The seller has your offer.');
    }

    /** A buyer follows the campaign without an offer. */
    public function register(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        abort_unless($this->page->isOpen($user), 404);
        $round = Round::query()->findOrFail($id);
        $this->checkKey($user, $round, $this->homes->home($round->listing_id) ?? abort(404));
        $this->deal->register($round->id, $user);

        return back()->with('message', 'You are registered. You hear the news of this property.');
    }

    /** What the agent may still change after the launch: who helps, the conveyancer, and the messages. The rules only until the first buyer registers. */
    public function settings(#[CurrentUser] User $user, Request $request, SetupController $setup, int $id): RedirectResponse
    {
        $round = $this->hosted($user, $id);
        $home = $this->homes->home($round->listing_id) ?? abort(404);
        $rules = $request->has('method') ? ['method', 'type', 'id', 'deposit', 'days', 'note', 'options.buyers', 'options.buyers.*', 'options.public', 'options.public.*', 'options.firm', 'options.deposit'] : [];
        $input = $request->validate(array_intersect_key(SetupController::rules(array_keys($setup->team($home)), isWhole: false), array_flip([...$rules, 'helpers', 'helpers.*', 'legal', 'legal.firm', 'legal.name', 'legal.email', 'legal.phone', 'legal.address', 'legal.reference', 'tells', 'options', 'options.near', 'options.hour'])), ['legal.email.email' => 'Type a full email address, such as name@example.com.']);
        $this->deal->settings($round, $input, $user);

        return back()->with('message', 'Saved.');
    }

    /** What a buyer typed, kept while they type. Only they can read it. */
    public function draft(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        abort_unless($this->page->isOpen($user), 404);
        $round = Round::query()->findOrFail($id);
        $this->checkKey($user, $round, $this->homes->home($round->listing_id) ?? abort(404));
        abort_unless($round->takesOffers(), 409);
        $data = $request->validate(['price' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'deposit' => ['nullable', 'integer', 'min:0', 'max:100'], 'days' => ['nullable', 'integer', 'min:0', 'max:365'], 'conditions' => ['nullable', 'array', 'max:5'], 'conditions.*' => [Rule::in(array_keys(Round::CONDITIONS))], 'words' => ['nullable', 'string', 'max:500'], ...Answers::legal(true), ...Answers::rules($round, true)]);
        $this->deal->register($id, $user);
        DB::table('offer_drafts')->upsert([['round_id' => $id, 'user_id' => $user->id, 'data' => Crypt::encryptString((string) json_encode($data)), 'created_at' => now(), 'updated_at' => now()]], ['round_id', 'user_id'], ['data', 'updated_at']);

        return back();
    }

    /** $500 more, or another step, with the same terms. */
    public function raise(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        abort_unless($this->page->isOpen($user), 404);
        $more = (int) $request->validate(['by' => ['required', 'integer', 'min:100', 'max:10000000']])['by'];
        $offer = Offer::query()->with('versions')->where(['round_id' => $id, 'user_id' => $user->id, 'status' => 'in'])->firstOrFail();
        $this->deal->raise($offer, $user, $more * 100);

        return back()->with('message', 'Sent. Your offer is '.Version::money($offer->refresh()->load('versions')->now()->price).' now.');
    }

    public function progress(#[CurrentUser] User $user, Request $request, int $id, int $offer): RedirectResponse
    {
        [, $one] = $this->chosen($user, $id, $offer);
        $input = $request->validate(['to' => ['required', Rule::in(array_keys(Offer::PROGRESS))], 'words' => ['nullable', 'string', 'max:300']]);
        $this->deal->progress($one, $input['to'], $input['words'] ?? null, $user);

        return back()->with('message', 'Saved. The buyer hears it now.');
    }

    public function code(#[CurrentUser] User $user, Request $request, int $id, int $offer): RedirectResponse
    {
        [, $one] = $this->chosen($user, $id, $offer);
        abort_unless($this->code->isAsked(), 409);

        return back()->with('message', "A code is on its way to your mobile that ends in {$this->code->send($user, $one, $request->ip())}.");
    }

    public function back(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->deal->takeBack(Offer::query()->where(['round_id' => $id, 'user_id' => $user->id])->firstOrFail(), $user);

        return back()->with('message', 'You took your offer back.');
    }

    public function propose(#[CurrentUser] User $user, int $id, int $offer): RedirectResponse
    {
        [$round, $one] = $this->chosen($user, $id, $offer);
        $this->deal->propose($round, $one, $user);

        return back()->with('message', 'Sent to the seller. They decide.');
    }

    public function choose(#[CurrentUser] User $user, Request $request, int $id, int $offer): RedirectResponse
    {
        [$round, $one] = $this->chosen($user, $id, $offer);
        $input = $request->validate(['how' => ['nullable', 'string', 'max:300'], 'agrees' => ['nullable', 'boolean'], 'code' => ['nullable', 'string', 'max:10']]);
        $this->code->check($user, $one, $input['code'] ?? null);
        $this->deal->choose($round, $one, $user, $input['how'] ?? null, (bool) ($input['agrees'] ?? false));

        return back()->with('message', 'Saved. Every buyer hears it now.');
    }

    public function fell(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->deal->fell($this->hosted($user, $id), $user, $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason']);

        return back()->with('message', 'Saved. You can choose another offer.');
    }

    public function finish(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->deal->finish($this->hosted($user, $id), $user);

        return back()->with('message', 'Congratulations. Now mark the home as sold in its listing or your CRM.');
    }

    public function stop(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->deal->stop($this->hosted($user, $id), $user, $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason']);

        return back()->with('message', 'Stopped. Every buyer hears it now.');
    }

    public function later(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $round = $this->hosted($user, $id);
        $input = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']]);
        $this->deal->later($round, $this->end($this->homes->home($round->listing_id) ?? abort(404), $input), $user);

        return back()->with('message', 'Saved. Every buyer got the new time.');
    }

    public function clock(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $round = $this->hosted($user, $id);
        $to = $request->validate(['to' => ['required', Rule::in(['pause', 'resume', 'none'])]])['to'];
        $to === 'none' ? $this->deal->noClock($round, $user) : $this->deal->pause($round, $user, $to === 'pause');

        return back()->with('message', ['pause' => 'Paused. Every buyer knows it.', 'resume' => 'The countdown runs again. Every buyer knows it.', 'none' => 'The countdown ended. Every buyer knows it.'][$to]);
    }

    /** ID of a buyer. Each opening is in the record. */
    public function paper(#[CurrentUser] User $user, SafeFiles $files, int $id, int $offer, int $at): HttpResponse
    {
        [$round, $one] = $this->chosen($user, $id, $offer);
        $file = $one->id_files[$at] ?? abort(404);
        $round->step('id-opened', "Opened the ID of buyer {$one->number}.", app(HomeOwners::class)->sells($user->id, $round->listing_id) ? 'seller' : 'agent', $user->id, $one);

        return $files->open($file);
    }

    public function record(#[CurrentUser] User $user, Record $record, int $id): HttpResponse
    {
        $round = $this->hosted($user, $id);

        return $record->pdf($round, $this->homes->home($round->listing_id) ?? abort(404));
    }

    /** HQ can keep offers for the agent and the seller. The office of the agency then only looks. */
    private function mayAct(): bool
    {
        return EnsureAgencyMay::is($this->current, app(Settings::class), 'offers.by-agency');
    }

    /** A home that is closed, or not open to everyone yet, is there only for who offered already or has a key. */
    private function checkKey(User $user, Round $round, VisitHome $home): void
    {
        abort_unless(($home->isOpen && (! $home->isEarly || app(EarlyDoor::class)->mayOpen($home->id, $user->id))) || $round->offers()->where('user_id', $user->id)->exists(), 404);
    }

    private function hosted(User $user, int $id): Round
    {
        $round = Round::query()->findOrFail($id);
        abort_unless($this->view->isHost($user, $this->current->get(), $round->listing_id), 404);

        return $round;
    }

    /** @return array{Round, Offer} */
    private function chosen(User $user, int $id, int $offer): array
    {
        $round = $this->hosted($user, $id);

        return [$round, $round->offers()->with(['versions', 'user'])->findOrFail($offer)];
    }

    /** @param array<string, mixed> $input */
    private function end(VisitHome $home, array $input): CarbonImmutable
    {
        $end = CarbonImmutable::parse("{$input['day']} {$input['time']}", $home->zone)->utc();

        if ($end->lt(now()->addHour()) || $end->gt(now()->addDays(90))) {
            throw ValidationException::withMessages(['day' => 'Choose a time from one hour to 90 days from now.']);
        }

        return $end;
    }
}
