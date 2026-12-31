<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every referred person, for SRE: who waits, who has an agent, and what became of them. */
final readonly class AdminReferralsController
{
    public function __construct(private Desk $desk, private AgencyDirectory $agencies, private Audit $audit) {}

    public function index(Request $request): Response
    {
        [$kind, $step, $search] = [Kind::tryFrom((string) $request->query('kind')), array_key_exists((string) $request->query('step'), Referral::STEPS) ? (string) $request->query('step') : null, trim((string) $request->string('search')->limit(80, ''))];
        $page = $this->found($request)->with(['user:id,name,share_code', 'agent:id,name', 'wish:id,name'])->orderByRaw("step = 'new' desc")->latest('id')->paginate(30)->withQueryString();
        $names = $this->agencies->names(array_values(array_unique(array_filter(array_column($page->items(), 'agency_id')))));
        $steps = Referral::query()->sent()->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->toBase()->selectRaw('step, count(*) as total')->groupBy('step')->pluck('total', 'step');
        $kinds = Referral::query()->sent()->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $open = Referral::query()->sent()->with(['user:id,name,share_code', 'agent:id,name', 'wish:id,name'])->find($request->integer('open'));
        $open === null || $this->desk->joined($open);
        $open?->load('wish:id,name');

        return Inertia::render('referrals/admin', [
            'step' => $step, 'kind' => $kind?->value, 'search' => $search, 'asked' => (object) array_filter($request->only(['from', 'to', 'member', 'agent', 'state', 'given']), filled(...)), 'days' => $this->desk->days(), 'refused' => DB::table('referral_answers')->count(), 'steps' => Referral::STEPS, 'kinds' => array_map(fn (Kind $one): array => ['value' => $one->value, 'label' => $one->label()], Kind::cases()),
            'rows' => array_map(fn (Referral $one): array => $this->row($one, $names), $page->items()), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(),
            'byStep' => array_map(fn (string $key): int => (int) ($steps[$key] ?? 0), array_combine(array_keys(Referral::STEPS), array_keys(Referral::STEPS))),
            'byKind' => array_map(fn (Kind $one): array => ['label' => $one->label(), 'value' => (int) ($kinds[$one->value] ?? 0)], Kind::cases()),
            'open' => $open === null ? null : [...$this->row($open, $names), 'email' => $open->email, 'phone' => $open->phone, 'words' => $open->words, 'home' => $open->home_words, 'lines' => Details::lines($open->kind, $open->details), 'proved' => $open->proved_at !== null, 'wish' => $open->wish === null ? null : ['id' => $open->wish->id, 'name' => $open->wish->name], 'invited' => $open->invited, 'answers' => DB::table('referral_answers')->join('users', 'users.id', '=', 'agent_id')->where('referral_id', $open->id)->orderBy('referral_answers.id')->get(['name', 'answer'])->map(fn (stdClass $said): array => ['name' => $said->name, 'answer' => $said->answer]), 'agreed' => $open->agreed, 'why' => $open->ended_why,
                'history' => DB::table('referral_steps')->leftJoin('users', 'users.id', '=', 'referral_steps.user_id')->where('referral_id', $open->id)->orderBy('referral_steps.id')->get(['referral_steps.*', 'users.name'])->map(fn (stdClass $one): array => ['id' => $one->id, 'label' => Referral::STEPS[$one->step] ?? $one->step, 'words' => $one->words, 'who' => $one->name, 'at' => $one->created_at])],
        ]);
    }

    /** @return Builder<Referral> what the filters leave */
    private function found(Request $request): Builder
    {
        $input = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'member' => ['nullable', 'string', 'max:80'], 'agent' => ['nullable', 'string', 'max:80'], 'state' => ['nullable', 'string'], 'given' => ['nullable', 'string']]);
        $like = fn (?string $words): string => '%'.addcslashes(trim((string) $words), '%_\\').'%';
        $day = fn (string $day): CarbonImmutable => CarbonImmutable::parse($day, 'Australia/Melbourne');
        $search = trim((string) $request->string('search')->limit(80, ''));
        $step = (string) $request->query('step');
        $kind = Kind::tryFrom((string) $request->query('kind'));
        $states = ['accepted' => ['working', 'listed', 'won'], 'pending' => ['new', 'offered'], 'closed' => ['lost']];

        return Referral::query()->sent()->when(isset(Referral::STEPS[$step]), fn ($query) => $query->where('step', $step))->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))
            ->when($states[$input['state'] ?? ''] ?? null, fn ($query, array $steps) => $query->whereIn('step', $steps))
            // Somebody said no, or did not answer, and the member has not chosen again.
            ->when(($input['state'] ?? '') === 'rejected', fn ($query) => $query->refused())
            ->when(in_array($input['given'] ?? '', ['yes', 'no'], true), fn ($query) => ($input['given'] ?? '') === 'yes' ? $query->whereNotNull('agent_id') : $query->whereNull('agent_id'))
            ->when(filled($input['from'] ?? null), fn ($query) => $query->where('created_at', '>=', $day($input['from'])->startOfDay()->utc()))->when(filled($input['to'] ?? null), fn ($query) => $query->where('created_at', '<=', $day($input['to'])->endOfDay()->utc()))
            ->when(filled($input['member'] ?? null), fn ($query) => $query->whereHas('user', fn ($user) => $user->whereLike('name', $like($input['member']))->orWhereLike('email', $like($input['member']))))
            ->when(filled($input['agent'] ?? null), fn ($query) => $query->where(fn ($any) => $any->whereHas('agent', fn ($user) => $user->whereLike('name', $like($input['agent'])))->orWhereHas('wish', fn ($user) => $user->whereLike('name', $like($input['agent'])))))
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('name', $like($search))->orWhereLike('suburb', $like($search))->orWhereLike('postcode', $like($search))->orWhereLike('email', $like($search))->orWhereLike('phone', $like($search))
                // A deal code, such as BUY202600006, ends with the number of the lead.
                ->when(preg_match('/^(?:BUY|TEN|SELL|INV)\d{4}(\d{5,})$/i', $search, $code) === 1, fn ($more) => $more->orWhere('id', (int) ($code[1] ?? 0)))));
    }

    public function table(Request $request): StreamedResponse
    {
        return Sheet::download('sre-leads.csv', ['Deal code', 'Type', 'Date', 'Name', 'Phone', 'Email', 'Place', 'Created by', 'Role', 'Member code', 'Agent', 'Step'], $this->found($request)->with(['user:id,name,share_code', 'agent:id,name'])->lazyByIdDesc(200)->map(fn (Referral $one): array => [$one->code(), $one->kind->label(), $one->created_at->setTimezone('Australia/Melbourne')->toDateString(), $one->name, $one->phone, $one->email, $one->place(), $one->user?->name, Rows::from($one)['role'], $one->user?->share_code, $one->agent?->name, Referral::STEPS[$one->step] ?? $one->step]));
    }

    public function offer(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        // SRE passes it on, and never changes the agent. Only the member who sent it does that.
        $one = Referral::query()->where('step', 'new')->whereNotNull('wish_id')->findOrFail($id);

        if (in_array('rejected', $one->answersOf((int) $one->wish_id), true)) {
            throw ValidationException::withMessages(['agent' => 'This agent said no. The member chooses another one.']);
        }

        $this->desk->offer($one, (int) $one->wish_id, $user);
        $this->audit->record('referral.offered', "referral:{$one->id}", after: ['agent' => $one->agent_id]);

        return back()->with('message', 'Sent. You see here when the agent answers.');
    }

    public function end(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->sent()->whereNull('ended_at')->findOrFail($id);
        $input = $request->validate(['won' => ['required', 'boolean'], 'why' => ['required', 'string', 'max:200']], ['why.required' => 'Say why, in a few words.']);
        $this->desk->end($one, (bool) $input['won'], $input['why'], $user);
        $this->audit->record('referral.ended', "referral:{$one->id}", after: ['step' => $one->step]);

        return back()->with('message', 'Closed.');
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function row(Referral $one, array $names): array
    {
        return ['id' => $one->id, 'code' => $one->code(), 'state' => $one->state(), 'phone' => $one->phone, 'email' => $one->email, 'kind' => $one->kind->label(), 'toSre' => $one->kind->goesToSre(), 'name' => $one->name, 'place' => $one->place(), 'step' => $one->step, 'from' => $one->user === null ? 'Someone who left' : $one->user->name, 'fromId' => $one->user_id, 'fromRole' => Rows::from($one)['role'], 'agent' => $one->agent?->name, 'agency' => $names[$one->agency_id ?? 0] ?? null, 'listing' => $one->listing_id, 'at' => $one->created_at->toIso8601String()];
    }
}
