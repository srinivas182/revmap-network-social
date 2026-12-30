<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Every referred person, for SRE: who waits, who has an agent, and what became of them. */
final readonly class AdminReferralsController
{
    public function __construct(private Desk $desk, private AgencyDirectory $agencies, private Audit $audit, private Bonuses $bonuses) {}

    public function index(Request $request): Response
    {
        $step = array_key_exists((string) $request->query('step'), Referral::STEPS) ? (string) $request->query('step') : null;
        $kind = Kind::tryFrom((string) $request->query('kind'));
        $search = trim((string) $request->string('search')->limit(80, ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $page = Referral::query()->sent()->with(['user:id,name', 'agent:id,name', 'wish:id,name'])->when($step !== null, fn ($query) => $query->where('step', $step))->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))
            ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('suburb', $like)->orWhereLike('postcode', $like)->orWhereLike('email', $like)))
            ->orderByRaw("step = 'new' desc")->latest('id')->paginate(30)->withQueryString();
        $names = $this->agencies->names(array_values(array_unique(array_filter(array_column($page->items(), 'agency_id')))));
        $steps = Referral::query()->sent()->toBase()->selectRaw('step, count(*) as total')->groupBy('step')->pluck('total', 'step');
        $kinds = Referral::query()->sent()->toBase()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $open = Referral::query()->sent()->with(['user:id,name', 'agent:id,name', 'wish:id,name'])->find($request->integer('open'));

        return Inertia::render('referrals/admin', [
            'step' => $step, 'kind' => $kind?->value, 'search' => $search, 'steps' => Referral::STEPS, 'kinds' => array_map(fn (Kind $one): array => ['value' => $one->value, 'label' => $one->label()], Kind::cases()),
            'rows' => array_map(fn (Referral $one): array => $this->row($one, $names), $page->items()), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(),
            'byStep' => array_map(fn (string $key): int => (int) ($steps[$key] ?? 0), array_combine(array_keys(Referral::STEPS), array_keys(Referral::STEPS))),
            'byKind' => array_map(fn (Kind $one): array => ['label' => $one->label(), 'value' => (int) ($kinds[$one->value] ?? 0)], Kind::cases()),
            'open' => $open === null ? null : [...$this->row($open, $names), 'email' => $open->email, 'phone' => $open->phone, 'words' => $open->words, 'home' => $open->home_words, 'lines' => Details::lines($open->kind, $open->details), 'proved' => $open->proved_at !== null, 'wish' => $open->wish === null || $open->wish_id === $open->agent_id ? null : ['id' => $open->wish->id, 'name' => $open->wish->name], 'agreed' => $open->agreed, 'why' => $open->ended_why,
                'history' => DB::table('referral_steps')->leftJoin('users', 'users.id', '=', 'referral_steps.user_id')->where('referral_id', $open->id)->orderBy('referral_steps.id')->get(['referral_steps.*', 'users.name'])->map(fn (stdClass $one): array => ['id' => $one->id, 'label' => Referral::STEPS[$one->step] ?? $one->step, 'words' => $one->words, 'who' => $one->name, 'at' => $one->created_at])],
        ]);
    }

    public function offer(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->whereIn('step', ['new', 'offered'])->findOrFail($id);
        $this->desk->offer($one, (int) $request->validate(['agent' => ['required', 'integer']], ['agent.required' => 'Choose an agent from the list.'])['agent'], $user);
        $this->audit->record('referral.offered', "referral:{$one->id}", after: ['agent' => $one->agent_id]);

        return back()->with('message', 'Sent. You see here when the agent answers.');
    }

    public function end(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $one = Referral::query()->sent()->whereNull('ended_at')->findOrFail($id);
        $input = $request->validate(['won' => ['required', 'boolean'], 'why' => ['required', 'string', 'max:200']], ['why.required' => 'Say why, in a few words.']);
        $this->desk->end($one, (bool) $input['won'], $input['why'], $user);
        (bool) $input['won'] && $this->bonuses->movedIn($one);
        $this->audit->record('referral.ended', "referral:{$one->id}", after: ['step' => $one->step]);

        return back()->with('message', 'Closed.');
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function row(Referral $one, array $names): array
    {
        return ['id' => $one->id, 'kind' => $one->kind->label(), 'toSre' => $one->kind->goesToSre(), 'name' => $one->name, 'place' => $one->place(), 'step' => $one->step, 'from' => $one->user === null ? 'Someone who left' : $one->user->name, 'fromId' => $one->user_id, 'agent' => $one->agent?->name, 'agency' => $names[$one->agency_id ?? 0] ?? null, 'listing' => $one->listing_id, 'at' => $one->created_at->toIso8601String()];
    }
}
