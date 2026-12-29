<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\OwnerHomes;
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

    public function __construct(private Desk $desk, private PublicPeople $people, private CurrentRole $current, private OpenTimes $homes, private Bonuses $bonuses) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $role = $this->current->get();
        $sent = Referral::query()->where('user_id', $user->id)->with('agent:id,name')->latest('id')->limit(200)->get();
        $mine = Referral::query()->where('agent_id', $user->id)->whereNotIn('step', ['won', 'lost'])->latest('id')->limit(100)->get();
        $sum = Referral::query()->where('user_id', $user->id)->toBase()->selectRaw("count(*) as total, count(*) filter (where step in ('new', 'offered')) as waiting, count(*) filter (where step in ('working', 'listed')) as working, count(*) filter (where step = 'won') as won")->first();
        $homes = $mine->contains(fn (Referral $one): bool => $one->step === 'working' && $one->kind->goesToSre()) ? $this->homes->sales($user, $role) : [];

        return Inertia::render('referrals/index', [
            'isMine' => $role !== null && ! ReferralsModule::hasBoard($role->role),
            'kinds' => array_map(fn (Kind $one): array => ['key' => $one->value, 'label' => $one->label(), 'help' => $one->help(), 'toSre' => $one->goesToSre()], Kind::cases()), 'steps' => Referral::STEPS, 'toSre' => Desk::agreement(self::SRE),
            'counts' => array_map(intval(...), (array) $sum), 'homes' => $homes, 'least' => $this->bonuses->isOn() ? $this->bonuses->least() : null,
            'bonuses' => ! $this->bonuses->isOn() ? [] : DB::table('seller_bonus_parts as part')->join('seller_bonuses as bonus', 'bonus.id', '=', 'seller_bonus_id')->join('referrals', 'referrals.id', '=', 'bonus.referral_id')->where('part.user_id', $user->id)->orderByDesc('part.id')->limit(50)->get(['part.id', 'part.level', 'part.share', 'part.cents', 'bonus.ready_at', 'bonus.paid_at', 'referrals.suburb'])
                ->map(fn (stdClass $one): array => ['id' => $one->id, 'level' => (int) $one->level, 'share' => Bonuses::percent((int) $one->share), 'cents' => (int) $one->cents, 'suburb' => $one->suburb, 'readyAt' => $one->ready_at, 'paidAt' => $one->paid_at]),
            'sent' => $sent->map(fn (Referral $one): array => ['id' => $one->id, 'kind' => $one->kind->label(), 'name' => $one->name, 'place' => $one->place(), 'step' => $one->step, 'agent' => $one->step === 'offered' ? null : $one->agent?->name, 'why' => $one->step === 'lost' ? $one->ended_why : null, 'at' => $one->created_at->toIso8601String()]),
            // Before a yes, an agent sees a first name and a suburb, no more.
            'mine' => $mine->map(fn (Referral $one): array => $one->step === 'offered'
                ? ['id' => $one->id, 'kind' => $one->kind->label(), 'step' => $one->step, 'name' => strtok($one->name, ' ') ?: 'Someone', 'place' => trim("{$one->suburb} {$one->postcode}"), 'lead' => null, 'toSre' => $one->kind->goesToSre(), 'mayList' => false, 'at' => ($one->offered_at ?? $one->created_at)->toIso8601String()]
                : ['id' => $one->id, 'kind' => $one->kind->label(), 'step' => $one->step, 'name' => $one->name, 'place' => $one->place(), 'lead' => $one->lead_id, 'mayList' => $one->step === 'working' && $one->kind->goesToSre(), 'rate' => $one->rate === null ? null : Bonuses::percent($one->rate), 'at' => $one->created_at->toIso8601String()]),
        ]);
    }

    /** Agents to choose from, and the words that belong to each of them. */
    public function agents(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $found = $this->people->agents(array_values(array_diff($this->people->findAgents((string) $request->string('q')->trim()->limit(60, ''), 12), [$user->id])));
        $agencies = $this->people->agencies(array_values(array_filter(array_column($found, 'agencyId'))));

        return response()->json(array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name'], 'agency' => $agencies[$one['agencyId'] ?? 0]['name'] ?? null, 'agreement' => Desk::agreement($one['name'])], array_slice(array_values($found), 0, 8)));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $role = ($this->current->get() ?? abort(403))->role;
        $kind = Kind::from((string) $request->validate(['kind' => ['required', Rule::enum(Kind::class)]], ['kind.required' => 'Choose what they want.'])['kind']);
        $agent = $kind->goesToSre() ? null : ($this->people->agents([$request->integer('agent')])[$request->integer('agent')] ?? null);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:190'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber], 'street' => ['nullable', 'string', 'max:120'],
            'suburb' => [Rule::requiredIf($kind->goesToSre()), 'nullable', 'string', 'max:100'], 'state' => ['nullable', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['nullable', 'digits:4', new PostcodeInState], 'words' => ['nullable', 'string', 'max:600'],
            'agent' => [Rule::requiredIf(! $kind->goesToSre()), 'nullable', 'integer', fn (string $key, mixed $value, callable $fail) => $agent === null || $agent['id'] === $user->id ? $fail('Choose an agent from the list.') : null],
            'agree' => ['accepted'], 'agreement' => ['required', Rule::in([Desk::agreement($agent['name'] ?? self::SRE)])],
        ], ['name.required' => 'Write their name.', 'email.required_without' => 'Give an email or a phone number.', 'suburb.required' => 'Write the suburb of the home.', 'agent.required' => 'Choose an agent.', 'agree.accepted' => 'Ask them first, then tick the box.', 'agreement.in' => 'Something changed on this page. Please open it again.']);
        $this->desk->send($user, $role, $kind, $input, $agent['id'] ?? null);

        return back()->with('message', $agent === null ? 'Thank you. SRE finds the right agent for them.' : "Thank you. We sent it to {$agent['name']}.");
    }

    public function answer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->where(['agent_id' => $user->id, 'step' => 'offered'])->findOrFail($id);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $hasBonus = $yes && $this->bonuses->isOn() && $one->kind->goesToSre();
        $rate = $hasBonus ? (int) $request->validate(['rate' => ['required', 'integer', 'min:'.$this->bonuses->least(), 'max:500'], 'agree' => ['accepted']], ['rate.min' => 'At least '.Bonuses::percent($this->bonuses->least()).' of the sold price.', 'rate.max' => 'At most 5% of the sold price.', 'agree.accepted' => 'Tick the box to agree to the fee.'])['rate'] : null;
        $rate === null || $one->update(['rate' => $rate]);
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
                'kind' => 'residential', 'unit' => $said['unit'] ?? null, 'street_number' => $said['number'] ?? null, 'street' => $said['street'] ?? $one->street, 'suburb' => $one->suburb, 'state' => $one->state, 'postcode' => $one->postcode,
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
