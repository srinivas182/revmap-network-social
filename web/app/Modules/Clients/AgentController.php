<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\TypedAddress;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Search\Contracts\HomeMatcher;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use App\Platform\Support\PhoneNumber;
use App\Platform\Support\SafeFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** For a buyers agent: clients, what they look for, and the homes chosen for them. */
final class AgentController
{
    public function __construct(private readonly Show $show, private readonly HomeMatcher $matcher, private readonly Notifier $notifier, private readonly Messenger $messenger, private readonly SafeFiles $files, private readonly Settings $settings, private readonly PublicHomes $homes) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $all = Brief::query()->withCount(['picks', 'picks as liked_count' => fn ($pick) => $pick->where('answer', 'yes'), 'picks as waiting_count' => fn ($pick) => $pick->whereNull('answer')])->where('agent_id', $user->id)->orderByRaw("status in ('new', 'open') desc")->orderByDesc('id')->limit(200)->get();

        return Inertia::render('clients/index', [
            'clients' => $all->map(fn (Brief $one): array => [...$this->show->brief($one), 'email' => $one->email, 'homes' => (int) $one->getAttribute('picks_count'), 'liked' => (int) $one->getAttribute('liked_count'), 'waiting' => (int) $one->getAttribute('waiting_count'), 'fresh' => $one->isOpen() ? count($this->matcher->newer($one->wish, $one->looked_at)) : 0]),
            'answers' => Pick::query()->with('brief:id,name')->whereHas('brief', fn ($brief) => $brief->where('agent_id', $user->id))->whereNotNull('answered_at')->orderByDesc('answered_at')->limit(6)->get()->map(fn (Pick $one): array => ['id' => $one->id, 'brief' => $one->brief_id, 'name' => $one->brief->name, 'answer' => $one->answer, 'reply' => $one->reply, 'at' => $one->answered_at?->toIso8601String()]),
        ]);
    }

    public function show(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $brief = $this->mine($user, $id);
        $page = max(1, min(50, $request->integer('page', 1)));
        $found = $brief->isOpen() ? $this->matcher->find($brief->wish, $page) : ['total' => 0, 'homes' => []];
        $since = $brief->looked_at;
        $chosen = array_map(intval(...), $brief->picks()->whereNotNull('listing_id')->pluck('listing_id')->all());
        $brief->update(['looked_at' => now()]);

        return Inertia::render('clients/show', [
            'client' => [...$this->show->brief($brief), 'email' => $brief->email, 'phone' => $brief->phone, 'mayShare' => $this->mayShare($brief)], 'picks' => $this->show->picks($brief), 'chosen' => $chosen,
            'matches' => $found['homes'], 'total' => $found['total'], 'page' => $page, 'news' => $brief->isOpen() ? $this->matcher->newer($brief->wish, $since) : [], 'needsPaper' => (bool) $this->settings->get('clients.needs-paper'),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:80'], 'email' => ['required', 'email:rfc,filter', 'max:190'], 'phone' => ['required', 'string', 'max:20', new PhoneNumber], ...self::wishRules()], ['phone.required' => 'Type a phone number, so you can call them.']);
        $email = Str::lower($input['email']);

        if ($email === Str::lower($user->email) || Brief::query()->where(['agent_id' => $user->id, 'email' => $email])->whereIn('status', ['new', 'open'])->exists()) {
            throw ValidationException::withMessages(['email' => $email === Str::lower($user->email) ? 'This is your own email.' : 'You have an open brief for this email already.']);
        }

        $brief = Brief::query()->create(['agent_id' => $user->id, 'name' => $input['name'], 'email' => $email, 'phone' => $input['phone'] ?? null, 'wish' => $this->wish($input), 'words' => $input['words'] ?? null, 'token' => Str::random(40), 'looked_at' => now()]);
        $this->messenger->email($email, new Letter("{$user->name} looks for a home for you", 'Your home search', Str::before($brief->name, ' '), ["{$user->name} made a page for you on Social Real Estate.", 'There you see what they look for, the homes they chose, and you say what you think of each one.'], button: 'Open your page', link: url("/my-search/in/{$brief->token}"), note: 'The page is only for you. Do you not know this agent? Then do nothing.', key: 'clients.page'));

        return redirect("/clients/{$brief->id}")->with('message', "We sent an invitation to {$email}.");
    }

    public function wishFor(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id, true);
        $input = $request->validate(self::wishRules());
        $brief->update(['wish' => $this->wish($input), 'words' => $input['words'] ?? null]);

        return back()->with('message', 'Saved. The homes below fit the new brief.');
    }

    /** From the site, or typed for a home that is not on it. */
    public function pick(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id, true);
        $input = $request->validate(['home' => ['nullable', 'integer'], 'address' => ['nullable', Rule::requiredIf(! $request->filled('home') && ! str_starts_with((string) $request->string('link'), url('/property'))), 'string', 'max:160'], 'price' => ['nullable', 'string', 'max:60'], 'facts' => ['nullable', 'string', 'max:120'], 'link' => ['nullable', 'url:http,https', 'max:300'], 'note' => ['nullable', 'string', 'max:1000']], ['address.required' => 'Type the address.']);

        // A link to a home on this site is that home.
        preg_match('~^'.preg_quote(url('/property'), '~').'/[a-z0-9-]+-(\d+)(?:[?#]|$)~', $input['link'] ?? '', $found) === 1 && $input['home'] = (int) $found[1];

        if (! $this->mayShare($brief)) {
            throw ValidationException::withMessages(['home' => 'Your client says yes to your agreement first. Then you can share homes.']);
        }

        $home = isset($input['home']) ? (int) $input['home'] : null;
        $isKnown = $home === null && filled($input['address'] ?? null) && ($home = $this->homes->at($input['address'])) !== null;
        $home === null && blank($input['address'] ?? null) && throw ValidationException::withMessages(['link' => 'We do not know this home.']);

        if ($home !== null && ! $this->isPublic($home)) {
            throw ValidationException::withMessages(['link' => 'This home is not on the site any more.', 'home' => 'This home is not on the site any more.']);
        }

        // Typed twice: one line is enough.
        if ($home === null && $brief->picks()->whereNull('listing_id')->get()->contains(fn (Pick $one): bool => TypedAddress::same((string) ($one->other['address'] ?? ''), (string) $input['address']))) {
            throw ValidationException::withMessages(['address' => 'This address is on the list already.']);
        }

        if ($home !== null && $brief->picks()->where('listing_id', $home)->exists()) {
            throw ValidationException::withMessages([$isKnown ? 'address' : (isset($input['home']) && blank($input['link'] ?? null) ? 'home' : 'link') => 'This home is on the list already.']);
        }

        abort_if($brief->picks()->count() >= 200, 422, 'A list of 200 homes helps nobody. Take some away first.');
        $pick = $home === null ? $brief->picks()->create(['other' => ['address' => $input['address'], 'price' => $input['price'] ?? null, 'facts' => $input['facts'] ?? null, 'link' => $input['link'] ?? null], 'note' => $input['note'] ?? null]) : $brief->picks()->firstOrCreate(['listing_id' => $home], ['note' => $input['note'] ?? null]);

        // Ten homes in one hour are one alert.
        $pick->wasRecentlyCreated && $brief->user_id !== null && ($client = User::query()->whereKey($brief->user_id)->first()) !== null && $this->notifier->tell($client, new Alert(AlertKind::Client, "client.{$brief->id}.new.".now()->format('YmdH'), "{$user->name} chose a home for you", 'Say if you like it.', "/my-search/{$brief->id}"));

        return back()->with('message', $pick->wasRecentlyCreated ? ($isKnown ? "This home is on SRE, so we took it from here. {$brief->name} can see it now." : "{$brief->name} can see it now.") : 'It is on the list already.');
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id, int $pick): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null;
        $this->mine($user, $id, true)->picks()->findOrFail($pick)->update(['note' => $note]);

        return back()->with('message', 'Saved.');
    }

    public function drop(#[CurrentUser] User $user, int $id, int $pick): RedirectResponse
    {
        $this->mine($user, $id, true)->picks()->findOrFail($pick)->delete();

        return back()->with('message', 'Taken off the list.');
    }

    /** The agent's own agreement. A new paper needs a new yes. */
    public function paper(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id, true);
        $input = $request->validate(['paper' => ['required', 'file', 'mimes:pdf', 'max:10240'], 'until' => ['nullable', 'date_format:Y-m-d', 'after:today', 'before:'.today()->addYears(2)->toDateString()]], ['paper.mimes' => 'Choose a PDF.']);
        $brief->paper !== null && $brief->agreed === null && $this->files->drop([$brief->paper]);
        $brief->update(['paper' => $this->files->store('authorities', [$input['paper']])[0], 'paper_mark' => hash('sha256', (string) $input['paper']->get()), 'paper_until' => $input['until'] ?? null, 'agreed' => null]);
        $audit->record('client.paper-added', "client:{$brief->id}", after: ['mark' => $brief->paper_mark]);
        $letter = new Letter("{$user->name} sent you an agreement", 'Read it before you say yes', Str::before($brief->name, ' '), ["{$user->name} sent you their agreement. It says what they may do for you, what you pay and until when.", 'Take your time, and ask someone you trust when something is not clear.'], button: 'Read the agreement', link: url($brief->user_id === null ? "/my-search/in/{$brief->token}" : "/my-search/{$brief->id}"), key: 'clients.agreement');
        $client = $brief->user_id === null ? null : User::query()->whereKey($brief->user_id)->first();
        $client === null ? $this->messenger->email($brief->email, $letter) : $this->notifier->tell($client, new Alert(AlertKind::Client, "client.{$brief->id}.paper.{$brief->paper_mark}", $letter->subject, 'Read it before you say yes.', "/my-search/{$brief->id}", $letter));

        return back()->with('message', "{$brief->name} can read it now.");
    }

    public function open(#[CurrentUser] User $user, int $id): HttpResponse
    {
        return $this->files->open($this->mine($user, $id)->paper ?? abort(404));
    }

    public function end(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $how = $request->validate(['how' => ['required', Rule::in(['bought', 'ended', 'open'])]])['how'];
        $brief = $this->mine($user, $id);
        $brief->update(['status' => $how === 'open' && $brief->user_id === null ? 'new' : $how, 'ended_at' => $how === 'open' ? null : now()]);

        return back()->with('message', match ($how) {
            'bought' => 'Congratulations to both of you.', 'ended' => 'Ended. Your client can still read the page.', default => 'Open again.'
        });
    }

    public function again(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $brief = $this->mine($user, $id, true);
        abort_if($brief->user_id !== null, 409);
        $this->messenger->email($brief->email, new Letter("{$user->name} looks for a home for you", 'Your home search', Str::before($brief->name, ' '), ["{$user->name} made a page for you on Social Real Estate."], button: 'Open your page', link: url("/my-search/in/{$brief->token}"), note: 'The page is only for you.', key: 'clients.page'));

        return back()->with('message', 'Sent again.');
    }

    private function mine(User $user, int $id, bool $mustBeOpen = false): Brief
    {
        $brief = Brief::query()->where('agent_id', $user->id)->findOrFail($id);
        abort_if($mustBeOpen && ! $brief->isOpen(), 409, 'This search has ended. Open it again first.');

        return $brief;
    }

    private function mayShare(Brief $brief): bool
    {
        return ! $this->settings->get('clients.needs-paper') || $brief->hasAuthority();
    }

    private function isPublic(int $id): bool
    {
        return app(HomeLists::class)->some([$id]) !== [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function wish(array $input): array
    {
        return $this->matcher->clean(['market' => 'buy', ...array_filter(array_intersect_key($input, array_flip(['places', 'types', 'min', 'max', 'beds', 'baths', 'cars', 'land', 'features'])), fn (mixed $one): bool => $one !== null)]);
    }

    /** @return array<string, list<mixed>> */
    private static function wishRules(): array
    {
        return ['places' => ['array', 'max:20'], 'places.*' => ['string', 'max:100'], 'types' => ['array', 'max:10'], 'types.*' => ['string', 'max:40'], 'features' => ['array', 'max:15'], 'features.*' => ['string', 'max:60'], 'min' => ['nullable', 'integer', 'min:0'], 'max' => ['nullable', 'integer', 'min:0'], 'beds' => ['nullable', 'integer', 'between:0,20'], 'baths' => ['nullable', 'integer', 'between:0,20'], 'cars' => ['nullable', 'integer', 'between:0,20'], 'land' => ['nullable', 'integer', 'min:0'], 'words' => ['nullable', 'string', 'max:1000']];
    }
}
