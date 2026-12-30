<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Access\Contracts\MobileProof;
use App\Modules\Listings\Contracts\AgentHomes;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Places\Contracts\PostcodeInState;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use App\Platform\Support\PhoneNumber;
use App\Platform\Support\Sheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The page of a member: send somebody, see what became of them, and answer what SRE offers. */
final readonly class ReferController
{
    private const SRE = 'Social Real Estate';

    public function __construct(private Desk $desk, private PublicPeople $people, private CurrentRole $current, private OpenTimes $homes, private Bonuses $bonuses, private AgentHomes $homesOf, private MobileProof $proof, private PublicHomes $public, private Memberships $members) {}

    public function index(#[CurrentUser] User $user, Request $request, Rows $rows): Response
    {
        $role = $this->current->get();
        $kind = Kind::tryFrom((string) $request->query('kind'));
        $isAgent = $role?->role === Role::Agent || Referral::query()->where('agent_id', $user->id)->exists();
        $mine = $isAgent ? $rows->mine($user, $kind) : [];
        $homes = array_filter($mine, fn (array $one): bool => $one['step'] === 'working' && $one['toSre']) !== [] ? $this->homes->sales($user, $role) : [];

        return Inertia::render('referrals/index', [
            'kind' => $kind?->value, 'isAgent' => $isAgent, 'days' => $this->desk->days(), 'costs' => $isAgent ? $rows->costs($user) : null, 'mayAdd' => $role !== null && EnsureAgencyMay::isRole($role->role, app(Settings::class), 'leads.by-agency'),
            'kinds' => array_map(fn (Kind $one): array => ['key' => $one->value, 'label' => $one->label(), 'help' => $one->help(), 'toSre' => $one->goesToSre()], Kind::cases()), 'steps' => Referral::STEPS, 'toSre' => Desk::agreement(self::SRE),
            'asksCode' => $this->desk->asksCode(), 'choices' => ['types' => Details::TYPES, 'when' => Details::WHEN, 'tenure' => Details::TENURE], 'homes' => (object) $homes, 'sent' => $rows->sent($user, $kind), 'mine' => $mine,
            // Only what can still be changed, so the form opens with it.
            'drafts' => Referral::query()->whereIn('step', array_keys(Referral::UNSENT))->where('user_id', $user->id)->with('wish:id,name')->latest('id')->limit(50)->get()->map(fn (Referral $one): array => [
                ...$one->only(['id', 'step', 'name', 'phone', 'email', 'street', 'suburb', 'state', 'postcode', 'words', 'details', 'home_id', 'home_words', 'invited']), 'kind' => $one->kind->value, 'agent' => $one->wish === null ? null : $this->choice($one->wish->id),
            ]),
            'bonuses' => ! $this->bonuses->isOn() && ! $this->bonuses->forTenants() ? [] : DB::table('seller_bonus_parts as part')->join('seller_bonuses as bonus', 'bonus.id', '=', 'seller_bonus_id')->join('referrals', 'referrals.id', '=', 'bonus.referral_id')->where('part.user_id', $user->id)->orderByDesc('part.id')->limit(50)->get(['part.id', 'part.level', 'part.share', 'part.cents', 'bonus.ready_at', 'bonus.paid_at', 'bonus.kind', 'referrals.suburb'])
                ->map(fn (stdClass $one): array => ['id' => $one->id, 'level' => (int) $one->level, 'share' => Bonuses::percent((int) $one->share), 'cents' => (int) $one->cents, 'suburb' => $one->suburb, 'tenant' => $one->kind !== 'seller', 'readyAt' => $one->ready_at, 'paidAt' => $one->paid_at]),
        ]);
    }

    /** The same list as a file for Excel. */
    public function table(#[CurrentUser] User $user, Request $request, Rows $rows): StreamedResponse
    {
        $kind = Kind::tryFrom((string) $request->query('kind'));
        $isMine = $request->query('side') === 'mine';
        $all = $isMine ? $rows->mine($user, $kind) : $rows->sent($user, $kind);

        return Sheet::download('sre-leads.csv', ['Deal code', 'Type', 'Date', 'Name', 'Phone', 'Email', 'Place', 'Property', $isMine ? 'From' : 'Agent', 'Status', 'Notes'], array_map(fn (array $one): array => [$one['code'], $one['kind'], substr((string) $one['at'], 0, 10), $one['name'], $one['phone'], $one['email'], $one['place'], $one['home'], $isMine ? $one['from'] : $one['agent'], $one['state'], $one['words']], $all));
    }

    /** The percentage of this agent for every seller who is sent to them. */
    public function value(#[CurrentUser] User $user, Values $values): Response
    {
        abort_unless($this->bonuses->isOn(), 404);

        return Inertia::render('referrals/value', [...$values->of($user->id), 'most' => Values::MOST]);
    }

    public function keep(#[CurrentUser] User $user, Request $request, Values $values): RedirectResponse
    {
        abort_unless($this->bonuses->isOn(), 404);
        $least = $values->of($user->id)['least'];
        $rate = (float) $request->validate(['rate' => ['required', 'numeric', 'decimal:0,2', 'min:'.($least / 100), 'max:'.(Values::MOST / 100)]], ['rate.required' => 'Write a percentage, such as 0.2.', 'rate.numeric' => 'Write a number, such as 0.2.', 'rate.decimal' => 'At most 2 numbers after the point.', 'rate.min' => 'At least '.Bonuses::percent($least).'. SRE set this for you.', 'rate.max' => 'At most '.Bonuses::percent(Values::MOST).'.'])['rate'];
        $values->rate($user->id, (int) round($rate * 100));

        return back()->with('message', 'Saved. It counts for each seller you accept from now on.');
    }

    /** Agents to choose from, and the words that belong to each of them. */
    public function agents(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $found = $this->people->agents(array_values(array_diff($this->people->findAgents((string) $request->string('q')->trim()->limit(60, ''), 40), [$user->id])));
        // Only people who sell homes. An owner of an agency is there when they sell too.
        $codes = $this->members->with(Role::Agent)->whereKey(array_keys($found))->pluck('share_code', 'id');
        $found = array_filter($found, fn (array $one): bool => isset($codes[$one['id']]));
        $agencies = $this->people->agencies(array_values(array_filter(array_column($found, 'agencyId'))));

        return response()->json(array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'code' => $codes[$one['id']] ?? null, 'agency' => $agencies[$one['agencyId'] ?? 0]['name'] ?? null, 'agreement' => Desk::agreement($one['name'])], array_slice(array_values($found), 0, 8)));
    }

    /** @return array{id: int, name: string, code: string|null, agency: string|null, agreement: string}|null */
    private function choice(int $id): ?array
    {
        $one = $this->people->agents([$id])[$id] ?? null;

        return $one === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'code' => User::query()->whereKey($id)->value('share_code'), 'agency' => $one['agencyId'] === null ? null : ($this->people->agencies([$one['agencyId']])[$one['agencyId']]['name'] ?? null), 'agreement' => Desk::agreement($one['name'])];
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
        return response()->json(['days' => $this->desk->days(), 'least' => $this->bonuses->isOn() ? $this->bonuses->least() : null, 'leastFee' => $this->bonuses->forTenants() ? $this->bonuses->leastFee() : null, 'all' => Referral::query()->where(['agent_id' => $user->id, 'step' => 'offered'])->latest('id')->limit(20)->get()->map($this->offered(...))]);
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
        // The form asks for two names, as people know it. One name is kept.
        $request->has('first') && $request->merge(['name' => trim("{$request->input('first')} {$request->input('last')}")]);
        $kind = Kind::from((string) $request->validate(['kind' => ['required', Rule::enum(Kind::class)]], ['kind.required' => 'Choose what they want.'])['kind']);
        $old = $request->integer('id') === 0 ? null : Referral::query()->where('user_id', $user->id)->whereIn('step', array_keys(Referral::UNSENT))->findOrFail($request->integer('id'));
        $agent = $this->people->agents([$request->integer('agent')])[$request->integer('agent')] ?? null;
        $agent = $agent === null || $agent['id'] === $user->id ? null : $agent;
        $home = $request->integer('home_id') === 0 || $agent === null || $kind->goesToSre() ? null : (array_column($this->homesOf->of($agent['id'], $kind === Kind::Tenant), null, 'id')[$request->integer('home_id')] ?? null);
        $more = ['wish_id' => $agent['id'] ?? null, 'home_id' => $home['id'] ?? null, 'home_words' => $home === null ? null : mb_substr($home['address'], 0, 200)];
        $invites = $agent === null && $kind->goesToSre() && $request->boolean('invites');

        if ($request->boolean('draft')) {
            $rules = array_map(fn (array $one): array => array_map(fn (mixed $rule): mixed => $rule === 'required' ? 'nullable' : $rule, $one), Details::rules($kind));
            $input = $request->validate(['name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'string', 'max:190'], 'phone' => ['nullable', 'string', 'max:20'], 'street' => ['nullable', 'string', 'max:120'], 'suburb' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:3'], 'postcode' => ['nullable', 'digits:4'], 'words' => ['nullable', 'string', 'max:600'], ...$rules], ['name.required' => 'Write their name, so you find it again.']);
            $this->desk->draft($user, $role, $kind, [...$input, ...$more, 'invited' => $invites ? ['name' => trim("{$request->string('invite.first')->limit(40, '')} {$request->string('invite.last')->limit(40, '')}"), 'email' => (string) $request->string('invite.email')->limit(190, ''), 'phone' => (string) $request->string('invite.phone')->limit(20, '')] : null], $old);

            return back()->with('message', 'Saved for you. Nobody was told yet.');
        }

        $asksCode = $this->desk->asksCode();
        $input = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'first' => [Rule::requiredIf($request->has('first')), 'nullable', 'string', 'max:40'], 'last' => [Rule::requiredIf($request->has('first')), 'nullable', 'string', 'max:40'], 'email' => ['required', 'email:rfc,filter', 'max:190'],
            'phone' => ['required', 'string', 'max:20', new PhoneNumber, fn (string $key, mixed $value, callable $fail) => $asksCode && $this->proof->tidy((string) $value) === null ? $fail('Give their Australian mobile, such as 0412 345 678. The code goes there.') : null],
            'street' => [Rule::requiredIf($kind->goesToSre()), 'nullable', 'string', 'max:120'],
            'suburb' => [Rule::requiredIf($kind->goesToSre()), 'nullable', 'string', 'max:100'], 'state' => ['nullable', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['nullable', 'digits:4', new PostcodeInState], 'words' => ['nullable', 'string', 'max:600'],
            'invite.first' => [Rule::requiredIf($invites), 'nullable', 'string', 'max:40'], 'invite.last' => [Rule::requiredIf($invites), 'nullable', 'string', 'max:40'], 'invite.phone' => [Rule::requiredIf($invites), 'nullable', 'string', 'max:20', new PhoneNumber], 'invite.email' => [Rule::requiredIf($invites), 'nullable', 'email:rfc,filter', 'max:190', fn (string $key, mixed $value, callable $fail) => $invites && mb_strtolower((string) $value) === mb_strtolower($user->email) ? $fail('This is your own email.') : null],
            // A home of this agent, when there is one to choose.
            'home_id' => [Rule::requiredIf($agent !== null && ! $kind->goesToSre() && $this->homesOf->of($agent['id'], $kind === Kind::Tenant) !== []), 'nullable', 'integer'],
            'agent' => [Rule::requiredIf(! $invites), 'nullable', 'integer', fn (string $key, mixed $value, callable $fail) => $value !== null && $agent === null ? $fail('Choose an agent from the list.') : null],
            'agree' => ['accepted'], 'agreement' => ['required', Rule::in([Desk::agreement($kind->goesToSre() ? self::SRE : ($agent['name'] ?? ''))])], ...Details::rules($kind),
        ], ['name.required' => 'Write their name.', 'first.required' => 'Write the first name.', 'last.required' => 'Write the surname.', 'email.required' => 'Give their email.', 'phone.required' => $asksCode ? 'Give their mobile. The code goes there.' : 'Give their phone number.', 'home_id.required' => 'Choose the property.', 'invite.first.required' => 'Write the first name of the agent.', 'invite.last.required' => 'Write the surname of the agent.', 'invite.phone.required' => 'Give the mobile of the agent.', 'invite.email.required' => 'Give the email of the agent.', 'street.required' => 'Write the number and street of the home.', 'suburb.required' => 'Write the suburb of the home.', 'agent.required' => 'Choose an agent.', 'agree.accepted' => 'Ask them first, then tick the box.', 'agreement.in' => 'Something changed on this page. Please open it again.', ...Details::WORDS]);
        $one = $this->desk->send($user, $role, $kind, [...array_diff_key($input, ['invite' => 1, 'first' => 1, 'last' => 1]), ...$more, 'invited' => $invites ? ['name' => trim("{$input['invite']['first']} {$input['invite']['last']}"), 'email' => mb_strtolower((string) $input['invite']['email']), 'phone' => $input['invite']['phone']] : null, 'phone' => $asksCode ? $this->proof->tidy((string) $input['phone']) : ($input['phone'] ?? null)], $agent['id'] ?? null, $old, $request->ip(), $asksCode);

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

    public function answer(#[CurrentUser] User $user, Request $request, Values $values, int $id): RedirectResponse
    {
        $one = Referral::query()->where(['agent_id' => $user->id, 'step' => 'offered'])->findOrFail($id);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];

        if ($this->desk->late($one)) {
            throw ValidationException::withMessages(['yes' => "The {$this->desk->days()} days are over. This lead went to somebody else."]);
        }

        $isTenant = $this->bonuses->forTenants() && $one->kind === Kind::Tenant;

        if ($yes && ($isTenant || ($this->bonuses->isOn() && $one->kind->goesToSre()))) {
            $least = $this->bonuses->leastFee();
            $input = $request->validate(['agree' => ['accepted'], ...($isTenant ? ['fee' => ['required', 'integer', "min:{$least}", 'max:20000']] : [])], ['agree.accepted' => 'Tick the box to agree to the fee.', 'fee.required' => 'Write a sum in dollars.', 'fee.min' => "At least \${$least}.", 'fee.max' => 'At most $20,000.']);
            // A shop has another tax than a home, so it is kept from now on.
            $one->update($isTenant ? ['fee' => (int) $input['fee'], 'details' => [...$one->details ?? [], 'shop' => $one->home_id !== null && $this->public->find($one->home_id)?->kind === 'commercial']] : ['rate' => $values->of($user->id)['rate']]);
        }

        $this->desk->answer($one, $user, $yes);

        return back()->with('message', $yes ? "Accepted. Call {$one->name} soon: the number is here now." : 'All right. We ask somebody else.');
    }

    /** They bought, or they moved in. For a tenant this sends the invoice, when an agent agreed to one. */
    public function done(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->where('agent_id', $user->id)->whereIn('kind', [Kind::Buyer->value, Kind::Tenant->value])->findOrFail($id);
        $isDone = (bool) $request->validate(['done' => ['required', 'boolean']])['done'];
        abort_unless($one->step === ($isDone ? 'working' : 'won'), 409, 'This changed already. Please open the page again.');
        $isTenant = $one->kind === Kind::Tenant;

        if ($isDone) {
            $this->desk->end($one, true, $isTenant ? 'They moved in' : 'They bought a home', $user);
            $isTenant && $this->bonuses->movedIn($one);
        } else {
            $one->go('working', $user->id, 'The agent took it back', ['ended_why' => null]);
            $isTenant && $this->bonuses->fellThrough($one);
        }

        return back()->with('message', $isDone ? 'Well done. The person who sent them hears it.' : 'It is open again.');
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
