<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Billing\Contracts\HomeBills;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Leads\Contracts\HomeBuyers;
use App\Modules\Listings\Contracts\HomeFeatures;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\Rooms;
use App\Modules\Offers\Contracts\HomeOffers;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Tools\Contracts\BuyerTotals;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use App\Platform\Support\HomeTime;
use App\Platform\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** My Listings and Add Listing, for agents, agencies, their staff and property managers. */
final class ListingsController
{
    private const NEEDS = [
        'category' => 'Choose the type of property.', 'beds' => 'Count the bedrooms and the bathrooms. A house has one bedroom or more. Only a studio, a unit or a flat may have 0.', 'land_m2' => 'Type the land size.', 'building_m2' => 'Type the building size.', 'headline' => 'Write a headline.',
        'description' => 'Write 20 words or more.', 'price' => 'Type the price. You choose below if buyers see it.', 'rent_week' => 'Type the rent for a week.', 'street' => 'Fill in the street, suburb, state and postcode.',
    ];

    public function __construct(private readonly Listings $listings, private readonly CurrentRole $current, private readonly FileStore $files) {}

    public function index(#[CurrentUser] User $user, Request $request, Packages $packages): Response
    {
        $role = $this->current->get();
        $status = Status::tryFrom((string) $request->string('show'));
        $search = trim((string) $request->string('search')->limit(80, ''));
        $kind = Kind::tryFrom((string) $request->string('kind'));
        $for = in_array($request->query('for'), ['sale', 'rent'], true) ? $request->query('for') : null;
        $agent = $request->integer('agent');
        $mine = fn () => Listing::query()->ownedBy($user, $role);
        // Someone who sees only their own homes has nobody to choose from.
        $agents = in_array($role?->role, [Role::Agency, Role::Staff], true) ? User::query()->whereIn('id', $mine()->whereNotNull('agent_id')->select('agent_id'))->orderBy('name')->pluck('name', 'id')->all() : [];

        $chosen = fn () => $mine()->when($search !== '', fn ($query) => $query->matching($search))->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->when($for !== null, fn ($query) => $query->where('is_rental', $for === 'rent'))->when(isset($agents[$agent]), fn ($query) => $query->where('agent_id', $agent));

        $page = $chosen()->with(['agent:id,name', 'media' => fn ($media) => $media->where('kind', 'photo')->where('status', 'ready')])
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->latest('updated_at')->orderByDesc('id')->cursorPaginate(24)->withQueryString();

        $counts = $mine()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $weeks = $mine()->toBase()->where('published_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', published_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        return Inertia::render('listings/index', [
            'search' => $search, 'show' => $status?->value, 'kind' => $kind?->value, 'for' => $for, 'agent' => isset($agents[$agent]) ? $agent : null, 'agents' => (object) $agents, 'kinds' => array_map(fn (Kind $one): array => ['value' => $one->value, 'label' => $one->label()], Kind::cases()),
            'waits' => $role !== null && ! $role->approved && $role->role->needsAbn() ? ['id' => $role->id, 'status' => $role->status] : null,
            'listings' => array_map(fn (Listing $one): array => $this->card($one), $page->items()),
            'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
            'pills' => (object) $chosen()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn (mixed $total): int => (int) $total)->all(),
            'statuses' => array_map(fn (Status $one): array => ['key' => $one->value, 'label' => $one->label(), 'value' => (int) ($counts[$one->value] ?? 0)], Status::cases()),
            'photosFailed' => Media::query()->where('status', 'failed')->whereIn('listing_id', $mine()->select('id'))->count(),
            'byWeek' => array_map(function (int $ago) use ($weeks): array {
                $week = now()->subWeeks($ago)->startOfWeek()->toDateString();

                return ['at' => $week, 'total' => (int) ($weeks[$week] ?? 0)];
            }, range(7, 0)),
            'mayAdd' => $role !== null && $role->approved && EnsureAgencyMay::is($this->current, app(Settings::class), 'listings.by-agency') && $role->role !== Role::Seller, 'forPackage' => $packages->needed($role?->agencyId, false, 'residential') || $packages->needed($role?->agencyId, true, 'residential') ? $mine()->where('status', Status::Draft->value)->whereNull('package')->with('media')->limit(200)->get()->filter(fn (Listing $one): bool => $one->missing() === [])->count() : 0,
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::enum(Kind::class)], 'is_rental' => ['required', 'boolean'], ...Arr::only(ListingInput::rules(), ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode'])], ListingInput::WORDS);
        $this->refuseTwin(new Listing($input), $user);
        $listing = $this->listings->save(new Listing(['agency_id' => $this->current->get()?->agencyId, 'agent_id' => $user->id, 'created_by' => $user->id]), $input, $user);

        return redirect("/listings/{$listing->id}/edit?step=details");
    }

    /** A home that was let is finished. To rent it out again it gets a new listing, with the words and photos of the old one. */
    public function copy(#[CurrentUser] User $user, NewFromOld $maker, int $id): RedirectResponse
    {
        $old = $this->find($user, $id);
        abort_if($old->status !== Status::Let || $old->fromCrm(), 409, 'Only a home that is let gets a new listing this way.');
        $this->refuseTwin($old->replicate(), $user);
        // Pressed twice is one new listing.
        $new = Listing::query()->ownedBy($user, $this->current->get())->where(['status' => Status::Draft->value, 'is_rental' => true, 'postcode' => $old->postcode, 'street' => $old->street, 'street_number' => $old->street_number, 'unit' => $old->unit])->value('id') ?? $maker->make($old, $user)->id;

        return redirect("/listings/{$new}/edit?step=price")->with('message', 'A new listing, with the words and photos of the last one. Check the rent and the day it is free.');
    }

    public function create(): Response
    {
        return Inertia::render('listings/edit', ['listing' => null, 'options' => $this->options(), 'same' => null, 'sellers' => null, 'zone' => null, 'ai' => null]);
    }

    public function edit(#[CurrentUser] User $user, AiDesk $desk, int $id): Response|RedirectResponse
    {
        $listing = $this->find($user, $id)->load(['media', 'visits']);

        if ($listing->isFinished()) {
            return redirect("/listings/{$id}")->with('message', $listing->finished())->with('tone', 'bad');
        }

        $same = ! $listing->status->isPublic() && $listing->status !== Status::Draft ? null : $this->twin($listing, $user);

        return Inertia::render('listings/edit', ['listing' => $this->full($listing), 'options' => $this->options(), 'same' => $same, 'sellers' => $this->sellers($listing, $user), 'zone' => HomeTime::zone($listing->state), 'ai' => $desk->offer($user, $this->current->get()?->agencyId)]);
    }

    public function show(#[CurrentUser] User $user, Packages $packages, int $id): Response
    {
        $listing = $this->find($user, $id)->load(['media', 'visits', 'agent:id,name']);

        return Inertia::render('listings/show', [
            'asked' => $listing->is_rental ? (object) [] : (object) app(HomeBuyers::class)->asked($listing->id), 'buyer' => app(HomeBuyers::class)->of($listing->id),
            'helper' => app(Features::class)->enabled('listings.helper', $user), 'rated' => $listing->published_at === null ? null : app(BuyerTotals::class)->of($listing->id),
            'sellers' => $this->sellers($listing, $user), 'bills' => app(HomeBills::class)->of($user, $listing->id),
            'guide' => $listing->guide === null ? null : ['name' => $listing->guide['name'], 'on' => $listing->guide['on'], 'link' => $this->files->url($listing->guide['place'], $listing->guide['path'])], 'needsGuide' => $listing->guide === null && $listing->needsGuide() && in_array($listing->status, [Status::Active, Status::ComingSoon, Status::Draft], true),
            'offers' => app(HomeOffers::class)->of($listing->id, null), 'winner' => app(HomeOffers::class)->winner($listing->id), 'zone' => HomeTime::zone($listing->state), 'listing' => $this->full($listing), 'needsPackage' => $this->listings->needsPackage($listing), 'life' => app(PackageLife::class)->of([$listing->id])[$listing->id] ?? null, 'package' => $listing->package === null ? null : ($packages->names([$listing->package])[$listing->package] ?? null),
            'moves' => array_map(fn (Status $one): array => ['key' => $one->value, 'label' => $one->label()], $this->moves($listing)),
            'history' => $listing->events()->with('user:id,name')->limit(40)->get()->map(fn (ListingEvent $event): array => [
                'id' => $event->id, 'kind' => $event->kind, 'at' => $event->created_at->toIso8601String(), 'who' => $event->user->name ?? ($event->source === 'crm' ? 'Your CRM' : 'System'),
                'changes' => collect($event->changes)->except(['published_at', 'notes', 'crm_agent', 'agency_id', 'agent_id', 'created_by', 'external_id', 'guide', 'with_agents'])->map(fn (array $pair): array => array_map(fn (mixed $value): ?string => $value === null ? null : Str::limit(is_scalar($value) ? (string) $value : (string) json_encode($value), 80), $pair))->all(),
            ]),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->fromCrm(), 409, 'Change this in your CRM. It arrives here by itself.');
        abort_if($listing->isPutAway(), 409, 'This home is off the market. Open it as a draft first.');
        abort_if($listing->isFinished(), 409, $listing->finished());
        $input = $request->validate(ListingInput::rules(), ListingInput::WORDS);

        // A day that is over is no mistake when it was here before. A new one is.
        if (isset($input['available_on']) && $input['available_on'] !== $listing->available_on?->toDateString() && $input['available_on'] < now(HomeTime::zone($listing->state))->toDateString()) {
            throw ValidationException::withMessages(['available_on' => 'This day is over. Choose today or a later day.']);
        }

        // What the owner proved stays as it was proved.
        $change = Arr::except(self::terms($listing, $input), $listing->by_owner ? ['unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'is_rental'] : []);

        // Buyers are looking at a home that is live, so it cannot lose what it needed to go live.
        if ($listing->status !== Status::Draft) {
            $had = array_column($listing->load('media')->gaps(), 'field');
            self::ask(array_filter((clone $listing)->fill($change)->gaps(), fn (array $one): bool => ! in_array($one['field'], $had, true)));
        }

        $this->listings->save($listing, $change, $user);

        // The words are kept first, so nothing is lost. Then the page says what this step still needs.
        if ($request->boolean('must') && $listing->status === Status::Draft) {
            self::ask(array_filter($listing->load('media')->gaps(), fn (array $one): bool => $one['step'] === $request->string('at')->toString()));
        }

        return $request->filled('go') ? redirect("/listings/{$listing->id}/edit?step=".urlencode($request->string('go')->limit(12, '')->toString()).($request->boolean('need') ? '&need=1' : '')) : back()->with('message', 'Saved.');
    }

    /** @param array<int, array{field: string, step: string, words: string}> $gaps */
    private static function ask(array $gaps): void
    {
        $gaps === [] || throw ValidationException::withMessages(array_map(fn (array $one): string => self::NEEDS[$one['field']] ?? $one['words'].'.', array_column($gaps, null, 'field')));
    }

    public function move(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        $input = $request->validate(['status' => ['required', Rule::enum(Status::class)], 'sold_price' => ['nullable', 'integer', 'min:1', 'max:2000000000'], 'show_sold_price' => ['nullable', 'boolean'], 'sold_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'buyer' => ['nullable', 'array:lead,name,email,phone'], 'buyer.lead' => ['nullable', 'integer', Rule::in(array_keys(app(HomeBuyers::class)->asked($listing->id)))], 'buyer.name' => ['nullable', 'required_with:buyer.email,buyer.phone', 'string', 'max:120'], 'buyer.email' => ['nullable', 'email:rfc,filter', 'max:190'], 'buyer.phone' => ['nullable', 'string', 'max:25', new PhoneNumber]], ['buyer.name.required_with' => 'Write the name of the buyer.']);
        $to = Status::from($input['status']);

        // The one thing that may come later: what it was sold for. Fees and bonuses wait for it.
        if ($listing->status === Status::Sold && $to === Status::Sold && $listing->sold_price === null && filled($input['sold_price'] ?? null)) {
            $this->listings->save($listing, ['sold_price' => (int) $input['sold_price'], 'show_sold_price' => (bool) ($input['show_sold_price'] ?? false)], $user);

            return back()->with('message', 'The sold price is written down.');
        }

        // And who bought it, when the agent did not know it on the day. Whoever shared the home waits for this.
        if ($listing->status === Status::Sold && $to === Status::Sold && (isset($input['buyer']['lead']) || filled($input['buyer']['name'] ?? null)) && app(HomeBuyers::class)->of($listing->id) === null) {
            app(HomeBuyers::class)->keep($listing->id, $input['buyer'], $listing->sold_price, $user);

            return back()->with('message', 'The buyer is written down.');
        }

        abort_if($listing->isFinished(), 409, $listing->finished());
        abort_if($listing->fromCrm() && ! in_array($to, $this->moves($listing), true), 409, 'Change this in your CRM. It arrives here by itself.');

        if (in_array($to->value, Status::live(), true) && ! in_array($listing->status->value, Status::live(), true)) {
            $this->refuseTwin($listing, $user, 'status');
        }

        // A home that is ready but has no package yet: open the packages with this home chosen, in place of saying no.
        if (in_array($to->value, Status::live(), true) && in_array($to, $listing->status->next($listing->is_rental), true) && $listing->missing() === [] && $this->listings->needsPackage($listing)) {
            return redirect("/publish?homes={$listing->id}")->with('message', 'Choose a package. Then the home goes live.');
        }

        // A form sends numbers as text.
        $price = filled($input['sold_price'] ?? null) ? (int) $input['sold_price'] : null;

        // Both or neither: a home is never sold with its buyer lost on the way.
        DB::transaction(function () use ($listing, $to, $user, $input, $price): void {
            $this->listings->move($listing, $to, $user, $to === Status::Sold ? ['sold_price' => $price, 'show_sold_price' => $input['show_sold_price'] ?? true, 'sold_on' => $input['sold_on'] ?? now(HomeTime::zone($listing->state))->toDateString()] : []);

            if ($to === Status::Sold && (isset($input['buyer']['lead']) || filled($input['buyer']['name'] ?? null))) {
                app(HomeBuyers::class)->keep($listing->id, $input['buyer'], $price, $user);
            }
        });

        return redirect("/listings/{$listing->id}")->with('message', $to === Status::Active ? 'Your listing is live.' : "Changed to {$to->label()}.");
    }

    public function draft(#[CurrentUser] User $user, Request $request, Drafter $drafter, int $id): JsonResponse
    {
        return response()->json($drafter->draft($this->find($user, $id), $user, $this->current->get()?->agencyId, $request->boolean('photos')));
    }

    public function improve(#[CurrentUser] User $user, Request $request, Drafter $drafter, int $id): JsonResponse
    {
        $input = $request->validate(['how' => ['required', Rule::in(array_keys(Drafter::WAYS))], 'headline' => ['nullable', 'string', 'max:150'], 'description' => ['required', 'string', 'min:20', 'max:10000']]);

        return response()->json($drafter->improve($this->find($user, $id), $user, $this->current->get()?->agencyId, $input['how'], (string) ($input['headline'] ?? ''), $input['description']));
    }

    public function addPhotos(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isFinished(), 409, $listing->finished());
        $request->validate(['photos' => ['required', 'array', 'max:40'], 'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:30720'], 'kind' => ['nullable', Rule::in(['photo', 'floorplan'])]], ['photos.*.mimes' => 'Use JPG, PNG or WebP photos.', 'photos.*.max' => 'Use photos under 30 MB.']);
        $position = (int) $listing->media()->max('position');
        $again = 0;

        foreach (array_values((array) $request->file('photos')) as $index => $file) {
            $key = (string) hash_file('sha256', $file->getRealPath());

            if ($listing->media()->where('source_key', $key)->exists()) {
                $again++;

                continue;
            }

            $path = (string) $file->store('listing-uploads', 'local');
            $media = $listing->media()->create(['kind' => $request->input('kind') ?? 'photo', 'source' => "upload:{$path}", 'source_key' => $key, 'position' => $position + $index + 1]);
            MakePhoto::dispatch($media->id);
        }

        if ($again > 0) {
            throw ValidationException::withMessages(['photos' => $again === 1 ? 'This photo is here already, so we did not add it twice. Choose another one.' : "{$again} of these photos are here already, so we did not add them twice."]);
        }

        return back();
    }

    /** Colleagues who sell this home together with the first agent. Also for a home from a CRM that names only one. */
    public function agents(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isPutAway(), 409, 'This home is off the market. Open it as a draft first.');
        abort_if($listing->isFinished(), 409, $listing->finished());
        abort_if($listing->agency_id === null || $listing->by_owner, 404);
        $input = $request->validate(['agents' => ['present', 'array', 'max:3'], 'agents.*' => ['integer', 'distinct'], 'first' => ['nullable', 'integer']], ['agents.max' => 'A home can have four agents at most.']);
        $team = array_keys($directory->team($listing->agency_id));
        $first = $listing->agent_id;

        if (isset($input['first']) && (int) $input['first'] !== $first) {
            // The agency decides, and so does the agent who stands first now. The others cannot take the first place.
            abort_unless(self::mayLead($listing, $user, $this->current->get()?->role), 403);
            $first = in_array((int) $input['first'], $team, true) ? (int) $input['first'] : throw ValidationException::withMessages(['first' => 'Choose somebody of your team.']);
        }

        // The order is the order on the page of the home: second, third, fourth.
        $others = array_values(array_diff(array_intersect(array_map(intval(...), $input['agents']), $team), [$first]));

        // An agent who gives the first place away stays on the home. Only the agency takes somebody off it.
        if ($listing->agent_id === $user->id && $first !== $user->id && ! in_array($user->id, $others, true)) {
            $others = [...array_slice($others, 0, 2), $user->id];
        }

        $this->listings->save($listing, ['agent_id' => $first, 'with_agents' => $others], $user);

        return back()->with('message', 'Saved.');
    }

    /** The price guide as a PDF. A new one takes the place of the old one. */
    public function guide(#[CurrentUser] User $user, Request $request, FileStore $files, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isPutAway(), 409, 'This home is off the market. Open it as a draft first.');
        abort_if($listing->isFinished(), 409, $listing->finished());
        $request->validate(['guide' => ['required', 'file', 'mimes:pdf', 'max:10240']], ['guide.required' => 'Choose the PDF.', 'guide.mimes' => 'Use a PDF.', 'guide.max' => 'Use a PDF under 10 MB.']);
        $this->listings->keepGuide($listing, (string) $request->file('guide')->get(), Str::limit($request->file('guide')->getClientOriginalName(), 100, ''), $files, $user);

        return back()->with('message', 'The price guide is on the page of the home.');
    }

    public function dropGuide(#[CurrentUser] User $user, FileStore $files, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isPutAway(), 409, 'This home is off the market. Open it as a draft first.');
        abort_if($listing->isFinished(), 409, $listing->finished());
        // Online without it is not allowed there. A new one simply takes the place of the old one.
        if ($listing->needsGuide() && in_array($listing->status->value, Status::live(), true)) {
            throw ValidationException::withMessages(['guide' => 'In Victoria a home for sale needs it while it is online. Add the new one, and it takes the place of this one.']);
        }

        $listing->guide === null || $files->delete($listing->guide['place'], $listing->guide['path']);
        $this->listings->save($listing, ['guide' => null], $user);

        return back()->with('message', 'The price guide is gone.');
    }

    public function arrangePhotos(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isFinished(), 409, $listing->finished());

        foreach ($request->validate(['order' => ['required', 'array', 'max:200'], 'order.*' => ['integer', 'distinct']])['order'] as $position => $media) {
            $listing->media()->whereKey($media)->update(['position' => $position]);
        }

        $this->listings->touched($listing, ['photos']);

        return back();
    }

    public function photo(#[CurrentUser] User $user, Request $request, int $id, int $media): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isFinished(), 409, $listing->finished());
        $one = $listing->media()->findOrFail($media);

        if ($request->boolean('again')) {
            $one->update(['status' => 'waiting', 'error' => null, 'tries' => 0]);
            MakePhoto::dispatch($one->id);
        } else {
            $input = $request->validate(['caption' => ['sometimes', 'nullable', 'string', 'max:400'], 'room' => ['sometimes', 'nullable', Rule::in(PhotoRooms::NAMES)]], ['caption.max' => 'Use 400 letters or fewer.']);
            // A person looked at it now, so it is theirs.
            $one->update([...$input, 'by_ai' => false]);
            $this->listings->touched($listing, ['photos']);
        }

        return back();
    }

    public function removePhoto(#[CurrentUser] User $user, int $id, int $media): RedirectResponse
    {
        $listing = $this->find($user, $id);
        abort_if($listing->isFinished(), 409, $listing->finished());
        RemovePhoto::dispatchSync($listing->media()->findOrFail($media)->id);
        $this->listings->touched($listing, ['photos']);

        return back();
    }

    /** Another home of theirs at the same address that is on the site now. */
    private function twin(Listing $home, User $user): ?int
    {
        if ($home->street === null || $home->postcode === null) {
            return null;
        }

        $query = Listing::query()->ownedBy($user, $this->current->get())->whereIn('status', Status::live())->where(['postcode' => $home->postcode, 'is_rental' => $home->is_rental]);

        $same = fn (?string $words): string => mb_strtolower(trim((string) $words));
        $query->whereRaw("lower(trim(coalesce(unit, ''))) = ? and lower(trim(coalesce(street_number, ''))) = ? and lower(trim(street)) = ?", [$same($home->unit), $same($home->street_number), $same($home->street)]);

        return $home->exists ? $query->whereKeyNot($home->id)->value('id') : $query->value('id');
    }

    private function refuseTwin(Listing $home, User $user, string $field = 'street'): void
    {
        $twin = $this->twin($home, $user);
        $twin === null || throw ValidationException::withMessages([$field => 'You already have a live listing at this address.', 'same' => (string) $twin]);
    }

    private function find(User $user, int $id): Listing
    {
        return Listing::query()->ownedBy($user, $this->current->get())->findOrFail($id);
    }

    /**
     * The terms of a step join the ones that are here. A yearly rent also gives the weekly one, so search and packages can use it.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function terms(Listing $listing, array $input): array
    {
        if (array_key_exists('terms', $input)) {
            $input['terms'] = array_filter([...($listing->terms ?? []), ...($input['terms'] ?? [])], filled(...)) ?: null;
            isset($input['terms']['rent_year']) && $input['rent_week'] = max(1, (int) round((int) $input['terms']['rent_year'] / 52));
        }

        if (array_key_exists('auction_on', $input)) {
            $zone = HomeTime::zone($listing->state);
            $at = $input['auction_on'] === null || ($input['authority'] ?? $listing->authority) !== 'auction' ? null : CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $input['auction_on'], $zone);

            if ($at !== null && $at->isPast() && ! $at->equalTo($listing->auction_at ?? now())) {
                throw ValidationException::withMessages(['auction_on' => 'This time is over. Choose a day and time still to come.']);
            }

            $input['auction_at'] = $at?->utc();
            unset($input['auction_on']);
        }

        return $input;
    }

    /** @return list<Status> a CRM looks after its own homes, but knows nothing of our Early Access */
    private function moves(Listing $listing): array
    {
        $next = $listing->status->next($listing->is_rental);

        return ! $listing->fromCrm() ? $next : (in_array($listing->status, [Status::EarlyAccess, Status::ComingSoon], true) ? array_values(array_filter([$listing->status === Status::EarlyAccess ? Status::ComingSoon : null, Status::Active])) : []);
    }

    /** @return array{first: int|null, team: array<int, string>|object, with: list<int>, mayChoose: bool}|null who sells this home; null when nobody can be chosen */
    private function sellers(Listing $listing, User $user): ?array
    {
        if ($listing->agency_id === null || $listing->by_owner) {
            return null;
        }

        return ['first' => $listing->agent_id, 'team' => (object) app(AgencyDirectory::class)->team($listing->agency_id), 'with' => $listing->with_agents, 'mayChoose' => self::mayLead($listing, $user, $this->current->get()?->role)];
    }

    /** Who may choose the primary agent of a home. */
    private static function mayLead(Listing $listing, User $user, ?Role $role): bool
    {
        return ! $listing->fromCrm() && (in_array($role, [Role::Agency, Role::Staff], true) || $listing->agent_id === $user->id);
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'kinds' => array_map(fn (Kind $kind): array => ['key' => $kind->value, 'label' => $kind->label(), 'categories' => $kind->categories(), 'rooms' => $kind->hasRooms()], Kind::cases()),
            'states' => ListingInput::STATES,
            'features' => HomeFeatures::groups(), 'rooms' => Rooms::NAMES, 'authorities' => Terms::AUTHORITIES, 'leases' => Terms::LEASES,
        ];
    }

    /** @return array<string, mixed> */
    private function card(Listing $listing): array
    {
        return [
            'id' => $listing->id, 'address' => $listing->address(), 'price' => $listing->priceLabel(), 'status' => $listing->status->value, 'statusLabel' => $listing->status->label(), 'kind' => $listing->category ?? $listing->kind->label(), 'rental' => $listing->is_rental,
            'agent' => $listing->agent->name ?? $listing->crm_agent['name'] ?? null, 'fromCrm' => $listing->fromCrm(), 'photos' => $listing->media->count(), 'photo' => $listing->media->first()?->toView($this->files)['urls']['s'] ?? null,
            'changedAt' => $listing->updated_at->toIso8601String(), 'beds' => $listing->beds, 'baths' => $listing->baths, 'cars' => $listing->cars, 'land' => $listing->land_m2,
        ];
    }

    /** @return array<string, mixed> */
    private function full(Listing $listing): array
    {
        return [
            ...$listing->only(['id', 'category', 'is_rental', 'is_new', 'unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'show_address', 'price', 'price_text', 'show_price', 'show_costs', 'rent_week', 'bond', 'beds', 'baths', 'cars', 'land_m2', 'building_m2', 'rooms', 'headline', 'description', 'features', 'video_url', 'tour_url', 'sold_price', 'notes', 'bonus']),
            'terms' => (object) ($listing->terms ?? []), 'authority' => $listing->authority, 'auction_on' => $listing->auction_at?->setTimezone(HomeTime::zone($listing->state))->format('Y-m-d\TH:i'), 'available_on' => $listing->available_on?->toDateString(), 'kind' => $listing->kind->value, 'status' => $listing->status->value, 'statusLabel' => $listing->status->label(), 'address' => $listing->address(), 'priceLabel' => $listing->priceLabel(),
            'fromCrm' => $listing->fromCrm(), 'byOwner' => $listing->by_owner, 'missing' => $listing->missing(), 'gaps' => $listing->fromCrm() ? [] : $listing->gaps(), 'photosNeeded' => $listing->photosNeeded(), 'agent' => $listing->agent->name ?? $listing->crm_agent['name'] ?? null,
            'media' => $listing->media->map(fn (Media $one): array => $one->toEdit($this->files))->values(),
            'guide' => $listing->guide === null ? null : ['name' => $listing->guide['name'], 'on' => $listing->guide['on'], 'link' => $this->files->url($listing->guide['place'], $listing->guide['path'])], 'needsGuide' => $listing->needsGuide(),
            'visits' => $listing->visits->filter(fn (Visit $one): bool => $one->ends_at->isFuture())->values()->map(fn (Visit $one): array => ['id' => $one->id, 'start' => $one->starts_at->toIso8601String(), 'end' => $one->ends_at->toIso8601String()]),
            'publishedAt' => $listing->published_at?->toIso8601String(), 'soldOn' => $listing->status === Status::Sold ? $listing->sold_on?->toIso8601String() : null, 'changedAt' => $listing->updated_at->toIso8601String(),
        ];
    }
}
