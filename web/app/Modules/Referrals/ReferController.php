<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Listings\Contracts\AgentHomes;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Platform\Roles\CurrentRole;
use App\Platform\Support\PhoneNumber;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The page of a member: send somebody, see what became of them, and answer what SRE offers. */
final readonly class ReferController
{
    private const SRE = 'Social Real Estate';

    public function __construct(private Desk $desk, private PublicPeople $people, private CurrentRole $current, private OpenTimes $homes, private Bonuses $bonuses, private AgentHomes $homesOf, private MobileProof $proof, private PublicHomes $public) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $role = $this->current->get();
        $sent = Referral::query()->sent()->where('user_id', $user->id)->with('agent:id,name')->latest('id')->limit(200)->get();
        $mine = Referral::query()->where('agent_id', $user->id)->whereNotIn('step', ['won', 'lost'])->latest('id')->limit(100)->get();
        $sum = Referral::query()->sent()->where('user_id', $user->id)->toBase()->selectRaw("count(*) as total, count(*) filter (where step in ('new', 'offered')) as waiting, count(*) filter (where step in ('working', 'listed')) as working, count(*) filter (where step = 'won') as won")->first();
        $homes = $mine->contains(fn (Referral $one): bool => $one->step === 'working' && $one->kind->goesToSre()) ? $this->homes->sales($user, $role) : [];

        return Inertia::render('referrals/index', [
            'isMine' => $role !== null && ! ReferralsModule::hasBoard($role->role),
            'kinds' => array_map(fn (Kind $one): array => ['key' => $one->value, 'label' => $one->label(), 'help' => $one->help(), 'toSre' => $one->goesToSre()], Kind::cases()), 'steps' => Referral::STEPS, 'toSre' => Desk::agreement(self::SRE),
            'asksCode' => $this->desk->asksCode(), 'choices' => ['types' => Details::TYPES, 'when' => Details::WHEN, 'tenure' => Details::TENURE, 'loan' => Details::LOAN],
            'drafts' => Referral::query()->whereIn('step', array_keys(Referral::UNSENT))->where('user_id', $user->id)->with('wish:id,name')->latest('id')->limit(20)->get()->map(fn (Referral $one): array => [
                ...$one->only(['id', 'step', 'name', 'phone', 'email', 'street', 'suburb', 'state', 'postcode', 'words', 'details', 'home_id', 'home_words']), 'kind' => $one->kind->value, 'agent' => $one->wish === null ? null : $this->choice($one->wish->id),
            ]),
            'counts' => array_map(intval(...), (array) $sum), 'homes' => $homes, 'least' => $this->bonuses->isOn() ? $this->bonuses->least() : null, 'leastFee' => $this->bonuses->forTenants() ? $this->bonuses->leastFee() : null,
            'bonuses' => ! $this->bonuses->isOn() && ! $this->bonuses->forTenants() ? [] : DB::table('seller_bonus_parts as part')->join('seller_bonuses as bonus', 'bonus.id', '=', 'seller_bonus_id')->join('referrals', 'referrals.id', '=', 'bonus.referral_id')->where('part.user_id', $user->id)->orderByDesc('part.id')->limit(50)->get(['part.id', 'part.level', 'part.share', 'part.cents', 'bonus.ready_at', 'bonus.paid_at', 'bonus.kind', 'referrals.suburb'])
                ->map(fn (stdClass $one): array => ['id' => $one->id, 'level' => (int) $one->level, 'share' => Bonuses::percent((int) $one->share), 'cents' => (int) $one->cents, 'suburb' => $one->suburb, 'tenant' => $one->kind !== 'seller', 'readyAt' => $one->ready_at, 'paidAt' => $one->paid_at]),
            'sent' => $sent->map(fn (Referral $one): array => ['id' => $one->id, 'kind' => $one->kind->label(), 'name' => $one->name, 'place' => $one->place(), 'step' => $one->step, 'toSre' => $one->kind->goesToSre(), 'agent' => $one->step === 'offered' && $one->kind->goesToSre() ? null : $one->agent?->name, 'home' => $one->home_words, 'lines' => Details::lines($one->kind, $one->details), 'proved' => $one->proved_at !== null, 'why' => $one->step === 'lost' ? $one->ended_why : null, 'at' => $one->created_at->toIso8601String()]),
            // Before a yes, an agent sees a first name and a suburb, no more.
            'mine' => $mine->map(fn (Referral $one): array => $one->step === 'offered' ? $this->offered($one)
                : ['id' => $one->id, 'kind' => $one->kind->label(), 'step' => $one->step, 'name' => $one->name, 'place' => $one->place(), 'lead' => $one->lead_id, 'mayList' => $one->step === 'working' && $one->kind->goesToSre(), 'rate' => $one->rate === null ? null : Bonuses::percent($one->rate), 'fee' => $one->fee, 'at' => $one->created_at->toIso8601String()]),
        ]);
    }

    /** Agents to choose from, and the words that belong to each of them. */
    public function agents(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $found = $this->people->agents(array_values(array_diff($this->people->findAgents((string) $request->string('q')->trim()->limit(60, ''), 12), [$user->id])));
        $agencies = $this->people->agencies(array_values(array_filter(array_column($found, 'agencyId'))));

        return response()->json(array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'agency' => $agencies[$one['agencyId'] ?? 0]['name'] ?? null, 'agreement' => Desk::agreement($one['name'])], array_slice(array_values($found), 0, 8)));
    }

    /** @return array{id: int, name: string, agency: string|null, agreement: string}|null */
    private function choice(int $id): ?array
    {
        $one = $this->people->agents([$id])[$id] ?? null;

        return $one === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'agency' => $one['agencyId'] === null ? null : ($this->people->agencies([$one['agencyId']])[$one['agencyId']]['name'] ?? null), 'agreement' => Desk::agreement($one['name'])];
    }

    /**
     * Before a yes, an agent sees a first name and a suburb, and what the person wants. No number, no street.
     *
     * @return array<string, mixed>
     */
    private function offered(Referral $one): array
    {
        return ['id' => $one->id, 'kind' => $one->kind->label(), 'step' => $one->step, 'name' => strtok($one->name, ' ') ?: 'Someone', 'place' => trim("{$one->suburb} {$one->postcode}"), 'home' => $one->home_words, 'lines' => Details::lines($one->kind, $one->details), 'proved' => $one->proved_at !== null, 'lead' => null, 'rate' => null, 'toSre' => $one->kind->goesToSre(), 'mayList' => false, 'at' => ($one->offered_at ?? $one->created_at)->toIso8601String()];
    }

    /** What waits for a yes, for the page Leads of an agent. */
    public function waiting(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json(['least' => $this->bonuses->isOn() ? $this->bonuses->least() : null, 'leastFee' => $this->bonuses->forTenants() ? $this->bonuses->leastFee() : null, 'all' => Referral::query()->where(['agent_id' => $user->id, 'step' => 'offered'])->latest('id')->limit(20)->get()->map($this->offered(...))]);
    }

    /** The homes of this agent that a buyer or a tenant can want. */
    public function homes(Request $request): JsonResponse
    {
        $input = $request->validate(['agent' => ['required', 'integer'], 'kind' => ['required', Rule::in(['buyer', 'tenant'])]]);

        return response()->json($this->homesOf->of((int) $input['agent'], $input['kind'] === 'tenant'));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = ($this->current->get() ?? abort(403))->role;
        $kind = Kind::from((string) $request->validate(['kind' => ['required', Rule::enum(Kind::class)]], ['kind.required' => 'Choose what they want.'])['kind']);
        $old = $request->integer('id') === 0 ? null : Referral::query()->where('user_id', $user->id)->whereIn('step', array_keys(Referral::UNSENT))->findOrFail($request->integer('id'));
        $agent = $this->people->agents([$request->integer('agent')])[$request->integer('agent')] ?? null;
        $agent = $agent === null || $agent['id'] === $user->id ? null : $agent;
        $home = $request->integer('home_id') === 0 || $agent === null || $kind->goesToSre() ? null : (array_column($this->homesOf->of($agent['id'], $kind === Kind::Tenant), null, 'id')[$request->integer('home_id')] ?? null);
        $more = ['wish_id' => $agent['id'] ?? null, 'home_id' => $home['id'] ?? null, 'home_words' => $home === null ? null : mb_substr($home['address'], 0, 200)];

        if ($request->boolean('draft')) {
            $rules = array_map(fn (array $one): array => array_map(fn (mixed $rule): mixed => $rule === 'required' ? 'nullable' : $rule, $one), Details::rules($kind));
            $input = $request->validate(['name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'string', 'max:190'], 'phone' => ['nullable', 'string', 'max:20'], 'street' => ['nullable', 'string', 'max:120'], 'suburb' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:3'], 'postcode' => ['nullable', 'digits:4'], 'words' => ['nullable', 'string', 'max:600'], ...$rules], ['name.required' => 'Write their name, so you find it again.']);
            $this->desk->draft($user, $role, $kind, [...$input, ...$more], $old);

            return back()->with('message', 'Saved for you. Nobody was told yet.');
        }

        $asksCode = $this->desk->asksCode();
        $input = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'email' => ['nullable', ...($asksCode ? [] : ['required_without:phone']), 'email:rfc,filter', 'max:190'],
            'phone' => [Rule::requiredIf($asksCode), 'nullable', 'string', 'max:20', new PhoneNumber, fn (string $key, mixed $value, callable $fail) => $asksCode && $this->proof->tidy((string) $value) === null ? $fail('Give their Australian mobile, such as 0412 345 678. The code goes there.') : null],
            'street' => [Rule::requiredIf($kind->goesToSre()), 'nullable', 'string', 'max:120'],
            'suburb' => [Rule::requiredIf($kind->goesToSre()), 'nullable', 'string', 'max:100'], 'state' => ['nullable', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['nullable', 'digits:4', new PostcodeInState], 'words' => ['nullable', 'string', 'max:600'],
            'agent' => [Rule::requiredIf(! $kind->goesToSre()), 'nullable', 'integer', fn (string $key, mixed $value, callable $fail) => $value !== null && $agent === null ? $fail('Choose an agent from the list.') : null],
            'agree' => ['accepted'], 'agreement' => ['required', Rule::in([Desk::agreement($kind->goesToSre() ? self::SRE : ($agent['name'] ?? ''))])], ...Details::rules($kind),
        ], ['name.required' => 'Write their name.', 'email.required_without' => 'Give an email or a phone number.', 'phone.required' => 'Give their mobile. The code goes there.', 'street.required' => 'Write the number and street of the home.', 'suburb.required' => 'Write the suburb of the home.', 'agent.required' => 'Choose an agent.', 'agree.accepted' => 'Ask them first, then tick the box.', 'agreement.in' => 'Something changed on this page. Please open it again.', ...Details::WORDS]);
        $one = $this->desk->send($user, $role, $kind, [...$input, ...$more, 'phone' => $asksCode ? $this->proof->tidy((string) $input['phone']) : ($input['phone'] ?? null)], $agent['id'] ?? null, $old, $request->ip(), $asksCode);

        return back()->with('message', $asksCode ? "A code is on its way to the mobile of {$one->name}." : self::sent($kind, $agent['name'] ?? null));
    }

    private static function sent(Kind $kind, ?string $agent): string
    {
        return $kind->goesToSre() ? 'Thank you. SRE looks at it, and asks the right agent.' : "Thank you. We sent it to {$agent}. You see here when they say yes.";
    }

    public function code(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->where(['user_id' => $user->id, 'step' => 'code'])->with('wish:id,name')->findOrFail($id);
        $this->desk->prove($one, (string) $request->validate(['code' => ['required', 'string', 'max:10']], ['code.required' => 'Type the code.'])['code']);

        return back()->with('message', self::sent($one->kind, $one->wish?->name));
    }

    public function again(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->desk->code(Referral::query()->where(['user_id' => $user->id, 'step' => 'code'])->findOrFail($id), $request->ip());

        return back()->with('message', 'A new code is on its way. The old one does not work any more.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        Referral::query()->where('user_id', $user->id)->whereIn('step', array_keys(Referral::UNSENT))->findOrFail($id)->delete();

        return back()->with('message', 'Removed. Nobody was told.');
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->where(['agent_id' => $user->id, 'step' => 'offered'])->findOrFail($id);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $hasBonus = $yes && $this->bonuses->isOn() && $one->kind->goesToSre();
        $rate = $hasBonus ? (int) $request->validate(['rate' => ['required', 'integer', 'min:'.$this->bonuses->least(), 'max:500'], 'agree' => ['accepted']], ['rate.min' => 'At least '.Bonuses::percent($this->bonuses->least()).' of the sold price.', 'rate.max' => 'At most 5% of the sold price.', 'agree.accepted' => 'Tick the box to agree to the fee.'])['rate'] : null;
        $rate === null || $one->update(['rate' => $rate]);

        if ($yes && $this->bonuses->forTenants() && $one->kind === Kind::Tenant) {
            $least = $this->bonuses->leastFee();
            $fee = (int) $request->validate(['fee' => ['required', 'integer', "min:{$least}", 'max:20000'], 'agree' => ['accepted']], ['fee.required' => 'Write a sum in dollars.', 'fee.min' => "At least \${$least}.", 'fee.max' => 'At most $20,000.', 'agree.accepted' => 'Tick this first.'])['fee'];
            $isShop = $one->home_id !== null && $this->public->find($one->home_id)?->kind === 'commercial';
            $one->update(['fee' => $fee, 'details' => [...$one->details ?? [], 'shop' => $isShop]]);
        }

        $this->desk->answer($one, $user, $yes);

        return $yes && $one->lead_id !== null ? redirect("/leads/{$one->lead_id}")->with('message', 'It is yours. Call them soon.') : back()->with('message', 'All right. We ask somebody else.');
    }

    /** Which of the agent's homes came from this person. */
    /** One press: the lead becomes a draft listing with the address that is known already. */
    public function listing(#[CurrentUser] User $user, OwnerHomes $owners, int $id): RedirectResponse
    {
        $home = DB::transaction(function () use ($user, $owners, $id): int {
            $one = Referral::query()->where(['agent_id' => $user->id, 'step' => 'working'])->lockForUpdate()->findOrFail($id);
            abort_unless($one->kind->goesToSre(), 404);
            preg_match('/^\s*(?:(?<unit>[\w-]+)\s*\/\s*)?(?<number>\d+\w*(?:\s*-\s*\d+\w*)?)\s+(?<street>.+)$/u', (string) $one->street, $said, PREG_UNMATCHED_AS_NULL);
            $home = $owners->forAgent($user->id, $one->agency_id, [
                'kind' => $one->details['type'] ?? 'residential', 'unit' => $said['unit'] ?? null, 'street_number' => $said['number'] ?? null, 'street' => $said['street'] ?? $one->street, 'suburb' => $one->suburb, 'state' => $one->state, 'postcode' => $one->postcode,
            ], $user, $one->kind === Kind::Investor);
            $this->desk->listed($one, $home, $user);

            return $home;
        });

        return redirect("/listings/{$home}/edit")->with('message', 'The listing is started with what we know. Fill in the rest.');
    }

    public function home(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->where(['agent_id' => $user->id, 'step' => 'working'])->findOrFail($id);
        $home = (int) $request->validate(['home' => ['required', 'integer']], ['home.required' => 'Choose the home.'])['home'];
        abort_unless($one->kind->goesToSre() && $this->homes->mayRun($user, $this->current->get(), $home), 404);
        abort_if(Referral::query()->where('listing_id', $home)->exists(), 422, 'This home belongs to another referral already.');
        $this->desk->listed($one, $home, $user);

        return back()->with('message', 'Saved. The person who sent them can follow it now.');
    }
}
