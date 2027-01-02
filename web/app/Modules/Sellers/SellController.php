<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Billing\Contracts\HomePrices;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\PrepaidPackages;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Features;
use App\Platform\Support\PhoneNumber;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** For someone who sells: their home, proof that it is theirs, the whole cost, and alone or with an agent. */
final class SellController
{
    public function __construct(private readonly OwnerHomes $homes, private readonly PublicPeople $people, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user, Numbers $numbers): Response
    {
        $cards = Card::query()->with(['proofs', 'asks'])->where(['user_id' => $user->id, 'is_for_other' => false])->orderByDesc('id')->get();
        $links = Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->orderByDesc('id')->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all();
        $homes = $this->homes->of(array_values(array_unique([...$links, ...$cards->pluck('listing_id')->filter()->all()])));
        $agents = $this->people->agents(array_values(array_unique(array_filter(array_map(fn (SoldHome $one): ?int => $one->byOwner ? null : $one->agentId, $homes)))));

        return Inertia::render('sellers/home', [
            'months' => app(PackageLife::class)->ownerMonths(), 'invites' => $this->invites($user),
            'cards' => $cards->map(fn (Card $one): array => ['id' => $one->id, 'address' => $one->address(), 'category' => $one->category, 'beds' => $one->beds, 'baths' => $one->baths, 'cars' => $one->cars, 'hope' => $one->hope, 'isRental' => $one->is_rental, 'rent' => $one->rent, 'isYear' => $one->kind === 'commercial', 'photo' => $homes[$one->listing_id]->photo ?? null, 'home' => $one->listing_id, 'way' => $one->way, 'step' => self::step($one, $homes[$one->listing_id] ?? null), 'answers' => $one->asks->where('status', 'answered')->count()]),
            'homes' => array_values(array_map(fn (SoldHome $one): array => [...self::view($one), 'agent' => $agents[$one->agentId]['name'] ?? null, 'numbers' => $one->isLive ? $numbers->now($one->id) : null], array_filter($homes, fn (SoldHome $one): bool => in_array($one->id, $links, true)))),
        ]);
    }

    /** @return list<array{token: string, address: string, from: string, pays: bool}> */
    private function invites(User $user): array
    {
        $all = Seller::waitingFor($user);
        $homes = $this->homes->of(array_values($all->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all()));
        $names = User::query()->whereKey($all->pluck('invited_by')->filter()->all())->pluck('name', 'id');

        return array_values($all->filter(fn (Seller $one): bool => isset($homes[$one->listing_id]))->map(fn (Seller $one): array => ['token' => (string) $one->token, 'address' => $homes[$one->listing_id]->address, 'from' => (string) ($names[$one->invited_by] ?? 'Your agent'), 'pays' => $one->is_to_pay])->all());
    }

    public function create(): Response
    {
        return Inertia::render('sellers/card', ['card' => null, 'options' => self::options()]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = self::checked($request, $request->boolean('is_rental'));
        abort_if(Card::query()->where('user_id', $user->id)->count() >= 50, 422, 'You have 50 cards. Take one away first.');
        $card = Card::query()->create([...$input, 'user_id' => $user->id]);

        return redirect("/sell/cards/{$card->id}")->with('message', 'Saved. Only you can see it.');
    }

    public function edit(#[CurrentUser] User $user, int $id): Response
    {
        $card = $this->find($user, $id);

        return Inertia::render('sellers/card', ['card' => [...$card->only(['id', 'hope', 'sell_when', 'is_rental', 'rent', ...Card::HOME]), 'free_on' => $card->free_on?->toDateString(), 'isFixed' => $this->isFixed($card)], 'options' => self::options()]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $card = $this->find($user, $id);
        $input = self::checked($request, $card->is_rental);
        // SRE checked the papers of this address, so it stays.
        $card->update($this->isFixed($card) ? Arr::except($input, ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode']) : $input);

        return redirect("/sell/cards/{$card->id}")->with('message', 'Saved.');
    }

    public function destroy(#[CurrentUser] User $user, Papers $papers, PrepaidPackages $shelf, EventRecorder $events, int $id): RedirectResponse
    {
        $card = $this->find($user, $id);
        abort_if(! $card->is_rental && $shelf->of($user->id, $this->homes->place($card->only(Card::ADDRESS))) !== null, 409, 'You have a paid package for this home. Use it, or take your money back first.');
        abort_if($card->listing_id !== null || $card->asks->contains('status', 'chosen'), 409, 'This home has a listing. End that first.');
        $card->proofs->whereNull('files_gone_at')->each($papers->drop(...));
        DB::transaction(function () use ($card, $events, $user): void {
            $events->record(new CardDropped($user->id, $card->id));
            $card->delete();
        });

        return redirect('/sell')->with('message', 'The card is gone.');
    }

    public function show(#[CurrentUser] User $user, HomePrices $prices, PrepaidPackages $shelf, int $id): Response
    {
        $card = $this->find($user, $id);
        $home = $card->listing_id === null ? null : ($this->homes->of([$card->listing_id])[$card->listing_id] ?? null);
        $rule = StateRule::query()->find($card->state);
        $proof = $card->proofs->first();
        $asks = $card->asks->whereIn('status', ['asked', 'answered', 'no', 'chosen', 'ended'])->values();
        $people = $this->people->agents(array_values($asks->pluck('agent_id')->unique()->all()));
        $agencies = $this->people->agencies(array_values(array_unique(array_filter(array_column($people, 'agencyId')))));

        if ($card->is_rental) {
            return Inertia::render('sellers/let', [
                'card' => [...$card->only(['id', 'category', 'beds', 'baths', 'cars', 'land_m2', 'rent']), 'address' => $card->address(), 'isYear' => $card->kind === 'commercial', 'freeOn' => $card->free_on?->toDateString()],
                'proof' => $proof === null ? null : ['status' => $proof->status, 'reason' => $proof->reason, 'at' => $proof->created_at->toIso8601String()], 'relations' => Proof::RELATIONS, 'signing' => self::signing($card), 'home' => $home === null ? null : self::view($home),
                'asks' => $asks->map(fn (Ask $one): array => [
                    'id' => $one->id, 'status' => $one->status, 'name' => $people[$one->agent_id]['name'] ?? $one->agent->name, 'slug' => $people[$one->agent_id]['slug'] ?? null, 'photo' => $people[$one->agent_id]['photo'] ?? null, 'agency' => $agencies[$people[$one->agent_id]['agencyId'] ?? 0]['name'] ?? null,
                    'weeks' => $one->weeks, 'percent' => $one->percent, 'marketing' => $one->marketing, 'cost' => $one->yearly($card->rentWeek()), 'answer' => $one->answer, 'days' => $one->days, 'staysUntil' => $one->stays_until?->toDateString(), 'isBound' => $one->isBound(), 'asksToLeave' => $one->leave_asked_at !== null, 'leaveAnswer' => $one->leave_answer,
                ]),
                'most' => Desk::MOST, 'me' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            ]);
        }

        return Inertia::render('sellers/show', [
            'card' => [...$card->only(['id', 'category', 'state', 'beds', 'baths', 'cars', 'land_m2', 'hope', 'way', 'costs']), 'address' => $card->address(), 'ticked' => ($card->steps['version'] ?? null) === $rule?->version && $card->steps !== null],
            'proof' => $proof === null ? null : ['status' => $proof->status, 'reason' => $proof->reason, 'at' => $proof->created_at->toIso8601String()], 'relations' => Proof::RELATIONS, 'signing' => self::signing($card),
            'home' => $home === null ? null : self::view($home), 'life' => $this->life($card), 'lender' => $shelf->settlement($user), 'bought' => $shelf->of($user->id, $this->homes->place($card->only(Card::ADDRESS))), 'mayBuy' => $shelf->isOpen($user) && ! ($home->isLive ?? false) && ! ($home->isEnded ?? false), 'months' => app(PackageLife::class)->ownerMonths(), 'packages' => $card->hope === null ? [] : $prices->forSale($card->kind, $card->hope),
            'alone' => ['on' => $this->features->enabled('sellers.alone', $user) && ($rule->is_open ?? false), 'before' => $rule->before ?? [], 'later' => $rule->later ?? [], 'link' => $rule?->link, 'version' => $rule->version ?? 0],
            'asks' => $asks->map(fn (Ask $one): array => [
                'id' => $one->id, 'status' => $one->status, 'name' => $people[$one->agent_id]['name'] ?? $one->agent->name, 'slug' => $people[$one->agent_id]['slug'] ?? null, 'photo' => $people[$one->agent_id]['photo'] ?? null, 'agency' => $agencies[$people[$one->agent_id]['agencyId'] ?? 0]['name'] ?? null,
                'percent' => $one->percent, 'fixed' => $one->fixed, 'marketing' => $one->marketing, 'cost' => $one->cost($card->hope), 'answer' => $one->answer, 'days' => $one->days, 'staysUntil' => $one->stays_until?->toDateString(), 'isBound' => $one->isBound(), 'asksToLeave' => $one->leave_asked_at !== null, 'leaveAnswer' => $one->leave_answer, 'at' => $one->created_at->toIso8601String(),
            ]),
            'most' => Desk::MOST, 'me' => ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
        ]);
    }

    /**
     * The package that this owner paid, also after they left an agent.
     *
     * @return array<string, mixed>|null
     */
    private function life(Card $card): ?array
    {
        $homes = array_values(array_unique(array_filter([$card->listing_id, ...$card->asks->pluck('listing_id')->all()])));

        $of = collect(app(PackageLife::class)->of($homes))->where('byOwner', true);

        return $of->isEmpty() ? null : [...$of->last(), 'home' => $of->keys()->last()];
    }

    public function prove(#[CurrentUser] User $user, Request $request, Papers $papers, int $id): RedirectResponse
    {
        $card = $this->find($user, $id);
        $input = $request->validate([
            'relation' => ['required', Rule::in(array_keys(Proof::RELATIONS))], 'files' => ['required', 'array', 'min:1', 'max:4'], 'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'], 'signed' => ['required', 'string', 'min:3', 'max:120'], 'agree' => ['accepted'],
        ], ['files.required' => 'Add one paper that shows your name and this address.', 'files.*.mimes' => 'Use a PDF or a photo.', 'files.*.max' => 'Each file can be up to 10 MB.', 'signed.required' => 'Type your full name.', 'agree.accepted' => 'Tick the box to go on.', 'relation.required' => 'Choose one.']);

        if (in_array($card->proofs->first()?->status, ['waiting', 'ok'], true)) {
            throw ValidationException::withMessages(['files' => 'We have your papers already.']);
        }

        $card->proofs()->create(['user_id' => $user->id, 'relation' => $input['relation'], 'files' => $papers->store(array_values((array) $request->file('files'))), 'signed_words' => self::signing($card), 'signed_by' => trim($input['signed'])]);

        return back()->with('message', 'Thank you. A person at SRE looks at it, usually within one working day.');
    }

    public function costs(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $amount = ['nullable', 'numeric', 'min:0', 'max:1000000'];
        $input = $request->validate(['hope' => ['nullable', 'integer', 'min:1000', 'max:2000000000'], 'lawyer' => $amount, 'photos' => $amount, 'other' => $amount]);
        $card = $this->find($user, $id);
        $card->update(['hope' => $input['hope'] ?? $card->hope, 'costs' => array_filter(Arr::only($input, ['lawyer', 'photos', 'other']), fn (mixed $one): bool => $one !== null)]);

        return response()->json(['ok' => true]);
    }

    /** Seller Paid: the owner buys the package first, and gives the home to an agent after. */
    public function buy(#[CurrentUser] User $user, Request $request, PrepaidPackages $shelf, int $id): HttpResponse
    {
        $card = $this->find($user, $id);
        $input = $request->validate(['campaign' => ['required', 'string', 'max:40'], 'settlement' => ['nullable', 'boolean']], ['campaign.required' => 'Choose a package.']);
        $home = $card->listing_id === null ? null : ($this->homes->of([$card->listing_id])[$card->listing_id] ?? null);
        $life = $this->life($card);
        $wrong = match (true) {
            $card->is_rental => 'Your agent pays the package of a home for rent.', ! $card->isProved() => 'First, show SRE that the home is yours.', $card->hope === null => 'Type what you hope to sell for. The price of the package goes by it.', $home !== null && ($home->isLive || $home->isEnded) => 'This home is on the site already.',
            ($life['until'] ?? null) !== null => 'You have a paid package for this home already.', default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['package' => $wrong]);

        return Inertia::location($shelf->buy($user, $this->homes->place($card->only(Card::ADDRESS)), $card->address(), $card->kind, (int) $card->hope, $input['campaign'], "/sell/cards/{$card->id}", (bool) ($input['settlement'] ?? false)));
    }

    /** The owner does not need the package any more, and the home was never listed. */
    public function giveBack(#[CurrentUser] User $user, PrepaidPackages $shelf, int $id): RedirectResponse
    {
        $place = $this->homes->place($this->find($user, $id)->only(Card::ADDRESS));
        $toLender = $shelf->of($user->id, $place)['lender'] ?? false;
        $cents = $shelf->giveBack($user, $place);

        return back()->with('message', '$'.number_format($cents / 100, 2).($toLender ? ' goes back to the lender that paid for you.' : ' goes back to the card you paid with. Your bank needs up to 10 days.'));
    }

    /** Off the market for good. */
    public function stop(#[CurrentUser] User $user, PackageLife $packages, int $id): RedirectResponse
    {
        $life = $this->life($this->find($user, $id)) ?? abort(404);
        $packages->stop($user, (int) $life['home']);

        return back()->with('message', 'Your home is off the site, and the package has ended.');
    }

    /** Sells without an agent, where the state is open and the steps are ticked. */
    public function alone(#[CurrentUser] User $user, Request $request, Desk $desk, int $id): RedirectResponse
    {
        abort_unless($this->features->enabled('sellers.alone', $user), 404);
        $input = $request->validate(['version' => ['required', 'integer'], 'ticked' => ['array'], 'ticked.*' => ['integer', 'distinct']]);

        $listing = DB::transaction(function () use ($user, $input, $desk, $id): int {
            $card = Card::query()->with(['proofs', 'asks'])->where(['user_id' => $user->id, 'is_for_other' => false])->lockForUpdate()->findOrFail($id);
            $rule = StateRule::query()->findOrFail($card->state);
            $wrong = match (true) {
                $card->is_rental => 'A home for rent goes through an agent.', ! $rule->is_open => 'Selling without an agent is not open in your state now.', $rule->version !== (int) $input['version'] => 'The steps changed. Please read them again.', count($input['ticked'] ?? []) !== count($rule->before) => 'Tick each step first.',
                ! $card->isProved() => 'First, show SRE that the home is yours.', $card->asks->contains('status', 'chosen') => 'You have an agent for this home. End that first.', default => null,
            };
            $wrong === null || throw ValidationException::withMessages(['alone' => $wrong]);
            $card->steps = ['state' => $rule->state, 'version' => $rule->version, 'words' => $rule->before, 'at' => now()->toIso8601String()];
            $card->way = 'alone';
            $card->listing_id ??= $this->homes->start($user, $card->forListing());
            $card->save();
            $desk->link($card->listing_id, $user->id);
            $card->asks->whereIn('status', ['asked', 'answered'])->each($desk->drop(...));

            return $card->listing_id;
        });

        return redirect("/listings/{$listing}/edit?step=photos")->with('message', 'Now add photos and words. Everything else is filled in.');
    }

    /** Agents close to this home, or with these words in their name. */
    public function agents(#[CurrentUser] User $user, Request $request, HomeLists $lists, PlaceFinder $places, int $id): JsonResponse
    {
        $card = $this->find($user, $id);
        $find = trim((string) $request->string('find')->limit(60, ''));
        $slug = $places->slug($card->suburb, $card->state, $card->postcode);
        $ids = $find !== '' ? $this->people->findAgents($find, 12) : $lists->agentsIn($slug, 12);
        $ids = array_values(array_diff($ids === [] && $find === '' ? $this->people->agentsAfter(0, 12) : $ids, [$user->id]));
        $agents = $this->people->agents($ids);
        $agencies = $this->people->agencies(array_values(array_unique(array_filter(array_column($agents, 'agencyId')))));

        return response()->json(['near' => $find === '' && $ids !== [], 'agents' => array_values(array_filter(array_map(function (int $one) use ($agents, $agencies, $lists, $card): ?array {
            $agent = $agents[$one] ?? null;
            $counts = $agent === null ? [] : $lists->counts('agent', $one);

            return $agent === null ? null : ['id' => $one, 'name' => $agent['name'], 'slug' => $agent['slug'], 'photo' => $agent['photo'], 'headline' => $agent['headline'], 'agency' => $agencies[$agent['agencyId'] ?? 0]['name'] ?? null, 'colour' => $agencies[$agent['agencyId'] ?? 0]['colour'] ?? null, 'now' => $counts[$card->is_rental ? 'rent' : 'buy'] ?? 0, 'sold' => $counts[$card->is_rental ? 'let' : 'sold'] ?? 0, 'agreement' => Desk::agreement($agent['name'])];
        }, $ids)))]);
    }

    public function ask(#[CurrentUser] User $user, Request $request, Desk $desk, int $id): RedirectResponse
    {
        $card = $this->find($user, $id);
        $agent = $this->people->agents([$request->integer('agent')])[$request->integer('agent')] ?? throw ValidationException::withMessages(['ask' => 'We did not find this agent.']);
        $input = $request->validate(['phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'message' => ['nullable', 'string', 'max:1000'], 'agree' => ['accepted'], 'agreement' => ['required', Rule::in([Desk::agreement($agent['name'])])]], ['agree.accepted' => 'Tick the box, so we may send it.', 'agreement.in' => 'Please open the form again.']);
        $desk->ask($card, $agent['id'], $agent['agencyId'], $agent['name'], ['name' => $user->name, 'email' => $user->email, 'phone' => $input['phone'] ?? null], $input['message'] ?? null);

        return back()->with('message', "Sent to {$agent['name']}. You hear from us when they answer.");
    }

    public function drop(#[CurrentUser] User $user, Desk $desk, int $id): RedirectResponse
    {
        $desk->drop($this->own($user, $id));

        return back()->with('message', 'We told the agent.');
    }

    public function choose(#[CurrentUser] User $user, Desk $desk, int $id): RedirectResponse
    {
        $ask = $this->own($user, $id);
        $home = $desk->choose($ask, $user);

        return redirect("/sell/homes/{$home}")->with('message', "{$ask->agent->name} is your agent. They hear it now.");
    }

    public function leave(#[CurrentUser] User $user, Request $request, Desk $desk, int $id): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'Say why, in a few words.', 'reason.min' => 'Say a little more.']);
        $isDone = $desk->leave($ask = $this->own($user, $id), $input['reason'], $user);

        return redirect("/sell/cards/{$ask->card_id}")->with('message', $isDone ? 'It has ended. You can choose again.' : 'We asked your agent. You hear from us when they answer.');
    }

    /** Where this home stands, in one word for the badge and one for the next step. */
    public static function step(Card $card, ?SoldHome $home): string
    {
        return match (true) {
            $home !== null && $home->isEnded => $home->isRental ? 'let' : 'sold', $home !== null && $home->isLive => 'live', $home !== null => 'draft', $card->proofs->first()?->status === 'waiting' => 'checking', $card->proofs->first()?->status === 'refused' => 'papers',
            $card->asks->contains('status', 'answered') => 'answers', $card->asks->contains('status', 'asked') => 'asked', $card->isProved() => 'choose', default => 'private',
        };
    }

    /** @return array<string, mixed> */
    public static function view(SoldHome $one): array
    {
        return ['id' => $one->id, 'address' => $one->address, 'status' => $one->status, 'statusLabel' => $one->statusLabel, 'isDraft' => $one->isDraft, 'isLive' => $one->isLive, 'isEnded' => $one->isEnded, 'price' => $one->price, 'photo' => $one->photo, 'photos' => $one->photos, 'link' => $one->link, 'byOwner' => $one->byOwner, 'isRental' => $one->isRental, 'missing' => $one->byOwner || $one->payBy !== null ? $one->missing : [], 'needsPackage' => $one->needsPackage, 'askedToPay' => $one->payBy !== null && $one->needsPackage, 'days' => $one->daysOn];
    }

    private static function signing(Card $card): string
    {
        return "I may {$card->verb()} {$card->address()}. What I send is true, and I tell Social Real Estate when it changes.";
    }

    private function isFixed(Card $card): bool
    {
        return in_array($card->proofs->first()?->status, ['waiting', 'ok'], true);
    }

    private function find(User $user, int $id): Card
    {
        return Card::query()->with(['proofs', 'asks.agent:id,name'])->where(['user_id' => $user->id, 'is_for_other' => false])->findOrFail($id);
    }

    private function own(User $user, int $id): Ask
    {
        return Ask::query()->with(['card', 'agent'])->where('user_id', $user->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private static function options(): array
    {
        return ['kinds' => array_map(fn (Kind $kind): array => ['key' => $kind->value, 'label' => $kind->label(), 'categories' => $kind->categories(), 'rooms' => $kind->hasRooms()], Kind::cases()), 'states' => StateRule::query()->orderBy('state')->pluck('state')];
    }

    /**
     * What the form of a sale or of a rental asks, and nothing of the other one.
     *
     * @return array<string, mixed>
     */
    private static function checked(Request $request, bool $isRental): array
    {
        if (! $isRental) {
            return $request->validate(self::rules(), self::words());
        }

        $input = $request->validate([
            ...Arr::except(self::rules(), ['hope', 'sell_when']), 'kind' => ['required', Rule::in(['residential', 'commercial'])],
            'rent' => ['required', 'integer', 'min:50', 'max:100000000'], 'free_on' => ['nullable', 'date_format:Y-m-d', 'after:'.now()->subYears(2)->toDateString(), 'before:'.now()->addYears(2)->toDateString()],
        ], [...self::words(), 'rent.required' => 'Type the rent you hope for.', 'rent.min' => 'Type the whole rent, such as 520.', 'free_on.date_format' => 'Choose a day.', 'free_on.after' => 'Choose a day near now.', 'free_on.before' => 'Choose a day in the next two years.']);

        return [...$input, 'is_rental' => true];
    }

    /** @return array<string, list<mixed>> */
    private static function rules(): array
    {
        $number = fn (int $most): array => ['nullable', 'integer', 'min:0', "max:{$most}"];

        return [
            'kind' => ['required', Rule::in(['residential', 'land', 'rural', 'commercial', 'business'])], 'category' => ['required', 'string', 'max:40'], 'unit' => ['nullable', 'string', 'max:20', 'regex:/^(?=.*\d)[\w \-\/.]{1,20}$|^[A-Za-z]{1,2}$/'], 'street_number' => ['required', 'string', 'max:30'], 'street' => ['required', 'string', 'max:120'],
            'suburb' => ['required', 'string', 'max:80'], 'state' => ['required', Rule::exists('seller_states', 'state')], 'postcode' => ['required', 'digits:4', new PostcodeInState], 'beds' => $number(99), 'baths' => $number(99), 'cars' => $number(99), 'land_m2' => $number(100_000_000), 'hope' => ['nullable', 'integer', 'min:1000', 'max:2000000000'], 'sell_when' => ['required', Rule::in(['now', 'soon', 'later', 'unsure'])],
        ];
    }

    /** @return array<string, string> */
    private static function words(): array
    {
        return ['unit.regex' => 'A unit has a number or a letter, such as 2, 3A or G4.', 'category.required' => 'Choose the type.', 'street_number.required' => 'Type the number.', 'street.required' => 'Type the street.', 'suburb.required' => 'Type the suburb.', 'state.required' => 'Choose the state.', 'postcode.required' => 'Type the postcode.', 'postcode.digits' => 'Four numbers.', 'hope.min' => 'Type the whole price, such as 650000.'];
    }
}
