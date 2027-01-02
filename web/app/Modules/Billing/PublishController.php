<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Boosts\Contracts\EarlyHomes;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sellers\Contracts\SellerPays;
use App\Modules\Tasks\Contracts\NewTask;
use App\Modules\Tasks\Contracts\TaskBook;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Choose a package for one home or many, see the whole cost, and pay. */
final class PublishController
{
    public function __construct(private readonly CurrentRole $current, private readonly HomesToPublish $homes, private readonly Again $again) {}

    public function show(#[CurrentUser] User $user, Request $request, Till $till, Features $features, SellerPays $sellers): Response
    {
        $role = $this->current->get();
        $chosen = array_values(array_filter(array_map(intval(...), explode(',', (string) $request->string('homes')->limit(2000, '')))));
        $homes = $this->homes->waiting($user, $role);
        $homes = array_values(array_column([...$homes, ...($chosen === [] ? [] : $this->homes->waiting($user, $role, $chosen))], null, 'id'));
        $ready = $this->again->ready(array_column($homes, 'id'));
        $bought = $this->again->prepaid(array_column($homes, 'id'));
        // The agent asked for these homes, so the one who pays sees only them, with the package that the agent chose.
        $asked = $chosen !== [] && $request->filled('asked') && ($role?->can(Permission::Publish) ?? false) && ! self::mayChoose($role);
        $wish = $asked ? Campaign::tryFrom((string) $request->string('asked')) : null;
        $homes = $asked ? array_values(array_filter($homes, fn (array $one): bool => in_array($one['id'], $chosen, true))) : $homes;
        $every = self::onSale();
        $products = $every->filter(fn (Product $one): bool => $one->rules()->sells(self::buyer($role)))->map(fn (Product $one): Product => self::buyer($role) === 'seller' ? $one->forSeller() : $one);
        $values = $this->values($request);
        $payer = Payer::for($user, $role);
        $extra = (int) app(Settings::class)->get('billing.account-fee');
        // "Seller Paid" is for whoever sells a home for somebody else.
        $maySeller = ! $asked && in_array($role?->role, [Role::Agent, Role::Agency, Role::Staff], true) && $features->enabled('module.sellers', $user);
        $owners = $maySeller ? $sellers->sellers(array_column($homes, 'id')) : [];

        return Inertia::render('billing/publish', [
            'lender' => app(Settlement::class)->choice($user), 'maySeller' => $maySeller, 'asked' => $asked ? ['campaign' => $wish?->value] : null, 'usual' => app(EarlyHomes::class)->usual(), 'open' => $till->isOpen($user), 'codes' => $features->enabled('billing.codes', $user), 'mayPay' => $role?->can(Permission::Publish) ?? false, 'payer' => $payer->agency_id === null ? null : $payer->name, 'mayChoose' => $role !== null && self::mayChoose($role), 'runsTeam' => $role?->agencyId !== null && $role->can(Permission::Team), 'chosen' => $chosen, 'months' => $this->again->months(), 'backDays' => $this->again->days(), 'isOwner' => $role?->role === Role::Seller,
            'extra' => $extra, 'saved' => $payer->method['label'] ?? null, 'self' => $role->paysOwn ?? false, 'monthly' => $payer->monthly_limit === null ? null : max(0, $payer->monthly_limit - $payer->open()),
            'campaigns' => array_values($products->groupBy(fn (Product $one): string => (string) $one->rules()->campaign?->value)->map(fn (Collection $some, string $key): array => [
                'key' => $key, 'name' => $some->first()?->name, 'summary' => $some->first()?->summary, 'points' => $some->first()->points ?? [], 'words' => $some->first()?->rules()->words(), 'rental' => $some->first()?->rules()->campaign?->isRental(), 'credits' => $some->first()?->rules()->credits,
            ])->all()),
            'homes' => array_map(function (array $home) use ($every, $products, $values, $ready, $bought, $owners, $user, $extra): array {
                $value = $home['value'] ?? $values[$home['id']] ?? null;
                $paid = $ready[$home['id']] ?? null;
                $new = $bought[$home['id']] ?? null;
                $fees = [];

                foreach (Campaign::cases() as $campaign) {
                    $product = self::pick($products, $campaign, $home['rental'], $home['kind'], self::buyer($this->current->get()));
                    $fee = $product === null || $value === null ? null : $product->price()?->forHome($value, $campaign);

                    if ($product !== null) {
                        $fees[$campaign->value] = $fee === null ? null : ['now' => $product->rules()->first($fee), 'full' => $product->rules()->full($fee), 'later' => ['now' => $product->rules()->first($more = Checkout::later($fee, $extra)), 'full' => $product->rules()->full($more)]];
                    }
                }

                return [...$home, 'forSeller' => self::sellerMayBuy($every, $home), 'seller' => $owners[$home['id']] ?? null, 'paid' => $new !== null ? ['name' => $new->product->name, 'until' => null, 'rest' => 0, 'mine' => $new->user_id === $user->id] : ($paid === null ? null : ['name' => (string) Product::query()->whereKey($paid->product_id)->value('name'), 'until' => $paid->good_until?->toDateString(), 'rest' => $this->again->rest($paid), 'mine' => $paid->owner_id === $user->id]), 'value' => $value, 'needsValue' => $home['value'] === null, 'fees' => (object) $fees, 'ready' => $home['missing'] === []];
            }, $homes),
        ]);
    }

    /** Puts a home back on the site with a package that its owner paid before. */
    public function again(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $home = $this->homes->waiting($user, $this->current->get(), [$id])[0] ?? abort(404);

        if ($home['missing'] !== []) {
            throw ValidationException::withMessages(['order' => "{$home['address']} still needs: ".implode('; ', $home['missing']).'.']);
        }

        $this->again->use($id, $user);

        return redirect($this->current->get()?->role === Role::Seller ? '/sell' : "/listings/{$id}")->with('message', 'The home is on the site again. Nothing new to pay.');
    }

    public function store(#[CurrentUser] User $user, Request $request, Till $till, EarlyHomes $early, EventRecorder $events): HttpResponse
    {
        $role = $this->current->get();
        abort_if($role === null, 403);
        // The right can go while the page is open. The agent reads what to do now.
        $role->can(Permission::Publish) || throw ValidationException::withMessages(['order' => 'Your agency publishes for you now. Open this page again and press Send it to my agency.']);
        $request->validate(['who' => ['nullable', Rule::in(['agency', 'me'])]]);

        // The agency pays in its own login (Hitesh, 31 December 2026). Only its monthly bill needs nobody.
        if ($request->input('who') === 'agency' && self::mayChoose($role) && ! $request->boolean('monthly')) {
            throw ValidationException::withMessages(['order' => 'Your agency pays this one. Press “Send it to my agency”.']);
        }

        // An agent may take the bill of their own homes. The invoice then has their name, and the agency owes nothing.
        if ($request->input('who') === 'me' && self::mayChoose($role)) {
            $role = $role->paying();
        }

        $input = $request->validate(['homes' => ['required', 'array', 'min:1', 'max:100'], 'homes.*' => ['integer', 'distinct'], 'code' => ['nullable', 'string', 'max:30'], 'monthly' => ['nullable', 'boolean'], 'settlement' => ['nullable', 'boolean'], 'campaign' => ['required', Rule::enum(Campaign::class)], 'agent_days' => ['nullable', 'integer', 'min:1', 'max:30'], 'early_days' => ['nullable', 'integer', 'min:1', 'max:30'], 'tease' => ['nullable', 'boolean'], 'soon_days' => ['nullable', 'integer', 'min:0', 'max:14']]);
        $campaign = Campaign::from($input['campaign']);
        $values = $this->values($request);
        $homes = $this->homes->waiting($user, $role, array_values(array_map(intval(...), $input['homes'])));

        if (count($homes) !== count($input['homes'])) {
            throw ValidationException::withMessages(['order' => 'One of these homes is not waiting any more. Please choose again.']);
        }

        $products = Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get();
        $ready = $this->again->ready(array_column($homes, 'id')) + $this->again->prepaid(array_column($homes, 'id'));
        $orders = array_map(function (array $home) use ($products, $campaign, $values, $ready): Order {
            $product = self::pick($products, $campaign, $home['rental'], $home['kind'], self::buyer($this->current->get()));
            $value = $home['value'] ?? $values[$home['id']] ?? null;
            $problem = match (true) {
                // Nobody pays twice for one home.
                isset($ready[$home['id']]) => "{$home['address']} has a paid package already. Press “Put it on the site”.",
                $product === null => "{$campaign->label()} is not for {$home['address']}.", $value === null => "Type a price for {$home['address']}.", $home['missing'] !== [] => "{$home['address']} still needs: ".implode('; ', $home['missing']).'.', default => null,
            };

            return $problem === null ? new Order($product->id, $home['id'], $home['address'], $value) : throw ValidationException::withMessages(['order' => $problem]);
        }, $homes);

        if ($campaign === Campaign::PhasedRelease && isset($input['early_days'])) {
            $agents = (int) ($input['agent_days'] ?? $early->usual()['agents']);

            if ($agents + (int) $input['early_days'] >= $early->usual()['all']) {
                throw ValidationException::withMessages(['order' => "The first two steps together must be shorter than the {$early->usual()['all']} days of the campaign."]);
            }

            $early->plan(array_column($homes, 'id'), $agents, (int) $input['early_days'], (int) ($input['soon_days'] ?? $early->usual()['soon']), (bool) ($input['tease'] ?? false));
        }

        $to = $till->buy($user, $role, $orders, '/publish?homes='.implode(',', array_column($homes, 'id')), $input['code'] ?? null, (bool) ($input['monthly'] ?? false), settlement: (bool) ($input['settlement'] ?? false));
        // On the monthly bill, or free: it is live now, with no payment page in between.
        $bill = Bill::query()->with('lines')->where('user_id', $user->id)->whereIn('status', ['account', 'paid'])->where('updated_at', '>=', now()->subMinute())->whereHas('lines', fn ($line) => $line->where('subject_id', $homes[0]['id']))->latest('id')->first();

        if ($bill !== null) {
            $events->now(Paid::name(), 'bill', $bill->id);
            $request->session()->flash('live', BillingController::live($bill));
            $to = url('/listings');
        }

        return Inertia::location($to);
    }

    /** An agent of an agency says who pays. The owner, and who always pays alone, have nothing to choose. */
    private static function mayChoose(RoleContext $role): bool
    {
        return $role->agencyId !== null && ! $role->paysOwn && in_array($role->role, [Role::Agent, Role::PropertyManager], true);
    }

    /** Someone who may not pay asks the owner of the agency. The owner gets a task that opens the same page with the same homes. */
    public function ask(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, TaskBook $tasks, Notifier $notifier): RedirectResponse
    {
        $role = $this->current->get();
        abort_if($role?->agencyId === null || ($role->can(Permission::Publish) && ! self::mayChoose($role)), 409, 'You can publish this yourself.');
        $input = $request->validate(['homes' => ['required', 'array', 'min:1', 'max:100'], 'homes.*' => ['integer', 'distinct'], 'campaign' => ['nullable', Rule::enum(Campaign::class)]]);
        $homes = array_values(array_filter($this->homes->waiting($user, $role, array_values(array_map(intval(...), $input['homes']))), fn (array $one): bool => $one['missing'] === []));
        $owner = User::query()->find($directory->owner($role->agencyId));

        if ($homes === [] || $owner === null) {
            throw ValidationException::withMessages(['order' => 'One of these homes is not waiting any more. Please choose again.']);
        }

        $ids = array_column($homes, 'id');
        $what = count($homes) === 1 ? $homes[0]['address'] : count($homes).' homes';
        $wish = isset($input['campaign']) ? ' The wish is '.Campaign::from($input['campaign'])->label().'.' : '';
        $link = '/publish?homes='.implode(',', $ids).'&asked='.($input['campaign'] ?? 'any');
        $key = 'publish.ask.'.$role->agencyId.'.'.hash('xxh64', implode(',', $ids)).'.'.now()->toDateString();
        // The task tells the owner itself. While tasks are off, a message does.
        $given = $tasks->give(new NewTask($owner->id, mb_substr("Pay and publish: {$what}", 0, 150), $user->id, $role->agencyId, "{$user->name} asks you to choose a package and pay, so it goes live.{$wish}", link: $link, dueOn: Product::today()->toDateString(), key: $key));
        $given !== null || $notifier->tell($owner, new Alert(AlertKind::Home, $key, "{$user->firstName()} asks you to publish {$what}", "Everything is filled in. Choose the package and pay, and it is live.{$wish}", $link));

        return back()->with('message', "{$owner->name} looks at it now and pays for the package. Then your listing is active, and you get a message.");
    }

    /** Seller Paid: the seller of each home chooses the package and pays. It is theirs from the day the home is listed. */
    public function seller(#[CurrentUser] User $user, Request $request, Features $features, SellerPays $sellers): RedirectResponse
    {
        abort_unless($features->enabled('module.sellers', $user), 404);
        $input = $request->validate(['homes' => ['required', 'array', 'min:1', 'max:20'], 'homes.*' => ['integer', 'distinct'], 'seller' => ['array'], 'seller.*' => ['nullable', 'email:rfc,filter', 'max:190']], ['seller.*.email' => 'Type a full email address.']);
        $homes = array_values(array_filter($this->homes->waiting($user, $this->current->get(), array_values(array_map(intval(...), $input['homes']))), fn (array $one): bool => $one['missing'] === [] && ! $one['rental']));

        if (count($homes) !== count($input['homes'])) {
            throw ValidationException::withMessages(['order' => 'One of these homes is not waiting any more. Please choose again.']);
        }

        // Nobody is asked to pay for a package that does not exist.
        foreach ($homes as $home) {
            self::sellerMayBuy(self::onSale(), $home) || throw ValidationException::withMessages(['order' => "SRE has no package for this kind of property now: {$home['address']}. It stays a draft until there is one."]);
        }

        // A seller pays once. With a new agent, the package that is paid goes along.
        foreach ($homes as $home) {
            $this->again->paid($home['id']) !== null && throw ValidationException::withMessages(['order' => "The seller has paid for {$home['address']} already. Press “Put it on the site”."]);
        }

        // All or nothing, so nobody has to find out which seller was asked.
        $asked = DB::transaction(fn (): array => array_map(fn (array $one): string => $sellers->ask($user, $one['id'], $one['address'], $input['seller'][$one['id']] ?? null), $homes));

        return back()->with('message', implode(', ', array_unique($asked)).' has it now. You hear when the home is live.');
    }

    /** @return Collection<int, Product> every package for a home that has a price now */
    private static function onSale(): Collection
    {
        return Product::query()->with('prices')->where(['kind' => Kind::Listing->value, 'is_on' => true])->orderBy('position')->orderBy('id')->get()->filter(fn (Product $one): bool => $one->price() !== null);
    }

    /**
     * @param  Collection<int, Product>  $products
     * @param  array{rental: bool, kind: string}  $home
     */
    private static function sellerMayBuy(Collection $products, array $home): bool
    {
        return self::fitting($products->filter(fn (Product $one): bool => $one->rules()->sells('seller')), $home['rental'], $home['kind'])->isNotEmpty();
    }

    /** Some packages are only for sellers, or only for agents. */
    private static function buyer(?RoleContext $role): string
    {
        return $role?->role === Role::Seller ? 'seller' : 'agent';
    }

    /**
     * The package for exactly this kind of property wins over the one for every kind.
     *
     * @param  Collection<int, Product>  $products
     */
    public static function pick(Collection $products, Campaign $campaign, bool $rental, string $kind, ?string $for = null): ?Product
    {
        $found = self::fitting($products->filter(fn (Product $one): bool => $one->rules()->campaign === $campaign && $one->rules()->sells($for)), $rental, $kind)->sortByDesc(fn (Product $one): int => ($one->rules()->kinds === [] ? 0 : 2) + ($one->rules()->for === null ? 0 : 1))->first();

        return $for === 'seller' ? $found?->forSeller() : $found;
    }

    /**
     * Land and rural homes use the packages for homes, and a business the ones for shops and offices, when they have none of their own. Otherwise nobody could list them.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private static function fitting(Collection $products, bool $rental, string $kind): Collection
    {
        foreach (match ($kind) {
            'land' => ['land', 'residential', 'commercial'], 'rural' => ['rural', 'residential'], 'business' => ['business', 'commercial'], default => [$kind],
        } as $one) {
            $found = $products->filter(fn (Product $product): bool => $product->rules()->fits($rental, $one));

            if ($found->isNotEmpty()) {
                return $found;
            }
        }

        return $products->take(0);
    }

    /** @return array<int, int> home => a price typed only to work out the fee */
    private function values(Request $request): array
    {
        return collect((array) $request->input('values', []))->filter(fn (mixed $one): bool => is_numeric($one) && $one >= 1 && $one <= 2_000_000_000)->mapWithKeys(fn (mixed $one, int|string $id): array => [(int) $id => (int) $one])->all();
    }
}
