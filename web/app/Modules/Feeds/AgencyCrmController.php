<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** The agency's own page: connect a CRM, answer its questions, and see that all is well. */
final class AgencyCrmController
{
    public function __construct(private readonly CurrentRole $current, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user, AgencyListings $listings, Answers $answers): Response
    {
        $agency = $this->agency();
        // An agent sees the agency's link and their own, not those of colleagues.
        $connections = Connection::query()->where('agency_id', $agency)->when(! $this->runsAgency(), fn ($query) => $query->where(fn ($any) => $any->whereNull('user_id')->orWhere('user_id', $user->id)))->orderByDesc('is_on')->latest('id')->get();
        $ids = $connections->pluck('id');
        $people = User::query()->whereKey($connections->pluck('user_id')->filter())->pluck('name', 'id');
        $homesBy = $connections->isEmpty() ? [] : $listings->bySource($agency);
        $files = Message::query()->whereIn('connection_id', $ids)->where('way', 'by-hand')->withCount(['items as homes' => fn ($query) => $query->whereNotNull('connection_id')])->latest('id')->limit(5)->get();
        $busy = Item::query()->toBase()->whereIn('connection_id', $ids)->where('created_at', '>', now()->subDays(7))->selectRaw("connection_id, count(*) filter (where status = 'waiting') as waiting, count(*) filter (where status = 'failed') as failed")->groupBy('connection_id')->get()->keyBy('connection_id');
        $days = Item::query()->toBase()->whereIn('connection_id', $ids)->whereIn('status', ['new', 'changed'])->where('created_at', '>', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $homes = DB::table('feed_question_listings')->join('feed_questions', 'feed_questions.id', '=', 'question_id')->whereIn('connection_id', $ids)->selectRaw('question_id, count(*) as total')->groupBy('question_id')->pluck('total', 'question_id');
        $questions = Question::query()->whereIn('connection_id', $ids)->whereIn('id', $homes->keys())->orderByRaw('answer is not null')->orderBy('id')->limit(100)->get();

        return Inertia::render('feeds/crm', [
            'files' => $files->map(fn (Message $one): array => ['id' => $one->id, 'name' => $one->name ?? 'File', 'at' => $one->created_at->toIso8601String(), 'status' => $one->status, 'homes' => (int) $one->getAttribute('homes'), 'error' => $one->error]),
            'crms' => array_map(fn (Crm $one): array => ['key' => $one->value, 'label' => $one->label(), 'had' => $connections->contains(fn (Connection $link): bool => $link->crm === $one && $link->user_id === $this->owner($user)), 'open' => $this->features->enabled($one->switch(), $user)], Crm::cases()),
            'wishes' => Wish::query()->where('agency_id', $agency)->whereNull('told_at')->pluck('crm')->map(fn (Crm $one): string => $one->value),
            'connections' => $connections->map(fn (Connection $one): array => [
                'id' => $one->id, 'crm' => $one->crm->label(), 'code' => $one->code, 'on' => $one->is_on, 'steps' => $one->crm->steps($one->code),
                'link' => $this->isMine($one, $user) && $one->crm === Crm::Other ? $one->link() : null,
                'mine' => $this->isMine($one, $user), 'person' => $one->user_id === null ? null : ($people[$one->user_id] ?? null), 'open' => $this->features->enabled($one->crm->switch(), $user), 'pausedByUs' => ! $one->is_on && $one->paused_by !== 'agency', 'homes' => $homesBy[$one->source()] ?? 0,
                'givesAddress' => $one->crm->givesAddress(), 'collectsFrom' => $one->collect_from === null ? null : (string) parse_url($one->collect_from, PHP_URL_HOST), 'problem' => $one->collect_problem, 'message' => $one->crm->message($one->code, (string) $this->current->get()?->agencyName),
                'startedAt' => $one->created_at->toIso8601String(), 'firstAt' => $one->first_received_at?->toIso8601String(), 'lastAt' => $one->last_received_at?->toIso8601String(),
                'asked' => $one->asked_at !== null, 'ready' => $one->ready_at !== null, 'quiet' => $one->alert === 'quiet',
                // An agency is never shown a technical error. We already know, and we fix it.
                'fixing' => (int) ($busy->get($one->id)->failed ?? 0), 'waiting' => (int) ($busy->get($one->id)->waiting ?? 0),
                'compared' => ($one->compared['state'] ?? null) === 'done' ? $one->compared : null,
            ]),
            'questions' => $questions->map(fn (Question $one): array => ['id' => $one->id, 'words' => $one->words(), 'answer' => $one->answer, 'homes' => (int) $homes[$one->id], 'choices' => collect($answers->choices($one, $agency))->map(fn (string $label, string|int $value): array => ['value' => (string) $value, 'label' => $label])->values()]),
            'live' => $connections->isEmpty() ? 0 : count($listings->active($agency)),
            'needing' => $connections->isEmpty() ? [] : $listings->needing($agency),
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'mayManage' => $this->mayManage($user), 'runsAgency' => $this->runsAgency(), 'mayConnect' => $this->mayManage($user) && ($this->current->get()->approved ?? false), 'canEmail' => app(Messenger::class)->canEmail(),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        abort_unless($this->mayManage($user), 403);
        $input = $request->validate(['crm' => ['required', Rule::enum(Crm::class)], 'by_file' => ['sometimes', 'boolean']]);
        $crm = Crm::from($input['crm']);
        $isOpen = $this->features->enabled($crm->switch(), $user);
        // A file made in the CRM always works, even before that company has added us.
        abort_unless($isOpen || $request->boolean('by_file'), 422, 'This CRM is not open yet.');

        DB::transaction(function () use ($crm, $audit, $user, $isOpen): void {
            // Two presses must not make two links.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["feeds.connect.{$this->agency()}"]);

            $owner = $this->owner($user);

            if (Connection::query()->where(['agency_id' => $this->agency(), 'crm' => $crm->value, 'user_id' => $owner])->doesntExist()) {
                $connection = Connection::query()->create(['agency_id' => $this->agency(), 'user_id' => $owner, 'crm' => $crm, 'code' => Connection::newCode(), 'asked_at' => $crm->weAsk() && $isOpen ? now() : null]);
                $connection->newLink();
                $audit->record('feed.added', 'agency:'.$this->agency(), after: ['crm' => $crm->value, 'code' => $connection->code, 'by' => $owner === null ? 'agency' : 'agent']);
                // They hear from us when the real link opens.
                $isOpen || Wish::query()->updateOrCreate(['agency_id' => $this->agency(), 'crm' => $crm], ['user_id' => $user->id, 'told_at' => null]);
            }
        });

        return redirect('/crm');
    }

    /** The agency gives us an address. We try it at once, so a wrong one is noticed now and not tomorrow. */
    public function address(#[CurrentUser] User $user, Request $request, OutsideFile $files, ReaXml $reader, Inbox $inbox, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->mine($id, $user);
        abort_unless($connection->crm->givesAddress(), 422);
        $address = $request->validate(['address' => ['required', 'string', 'url:https', 'max:1000']], ['address.url' => 'The address must start with https://'])['address'];

        $body = '';

        try {
            $body = $files->fetch($address, Inbox::MOST_BYTES);
            // A new agency can have an address before its first home.
            $total = str_contains($body, '<propertyList') && ! str_contains($body, '<uniqueID') ? 0 : count($reader->read($body));
        } catch (Throwable $problem) {
            throw ValidationException::withMessages(['address' => match (true) {
                $problem instanceof RefusedFile => 'We could not open this address. Please copy it again.',
                $body !== '' => 'This address does not give a ReaXML file. Please choose REAXML in your CRM.',
                default => 'This address did not answer. Please check it and try again.',
            }]);
        }

        $connection->update(['collect_from' => $address, 'collected_hash' => null]);
        Collect::keep($connection, $body, $inbox);
        $audit->record('feed.address', 'agency:'.$this->agency(), after: ['crm' => $connection->crm->value, 'from' => parse_url($address, PHP_URL_HOST)]);

        return back()->with('message', $total === 0 ? 'It works. There are no homes in it yet. We look again every 15 minutes.' : "It works. {$total} ".Str::plural('home', $total).' found. We look again every 15 minutes.');
    }

    public function upload(#[CurrentUser] User $user, Request $request, Inbox $inbox, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->mine($id, $user);
        abort_unless($connection->is_on, 422, 'Start this CRM again first.');
        $file = $request->validate(['file' => ['required', 'file', 'extensions:xml', 'max:51200']], ['file.extensions' => 'Choose a file that ends in .xml'])['file'];
        $body = (string) $file->get();

        if (trim($body) === '') {
            throw ValidationException::withMessages(['file' => 'This file is empty.']);
        }

        $inbox->take($body, 'by-hand', $file->getClientOriginalName(), $connection);
        $audit->record('feed.file', 'agency:'.$this->agency(), after: ['crm' => $connection->crm->value]);

        return back()->with('message', 'We have your file. The homes appear in a moment.');
    }

    /** Pausing one CRM is also how an agency moves to another: its homes then follow the new one. */
    public function switch(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->mine($id, $user);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        abort_if($on && $connection->paused_by !== 'agency' && ! $connection->is_on, 422, 'We paused this one. Please contact us.');

        if ($on !== $connection->is_on) {
            $on ? $connection->resume() : $connection->pause('agency');
            $audit->record('feed.switched', 'agency:'.$this->agency(), after: ['on' => $on, 'crm' => $connection->crm->value, 'by' => 'agency']);
        }

        return back()->with('message', $on ? "{$connection->crm->label()} is on again." : "{$connection->crm->label()} is paused. Its homes stay as they are.");
    }

    /** Only before the first listing. After that, pausing keeps the history of each home. */
    public function destroy(#[CurrentUser] User $user, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->mine($id, $user);
        abort_if($connection->first_received_at !== null, 422, 'Homes have already come from it. Pause it instead.');
        $connection->delete();
        $audit->record('feed.removed', 'agency:'.$this->agency(), before: ['crm' => $connection->crm->value, 'code' => $connection->code]);

        return redirect('/crm');
    }

    public function wish(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->mayManage($user), 403);
        $crm = $request->validate(['crm' => ['required', Rule::enum(Crm::class)]])['crm'];
        Wish::query()->updateOrCreate(['agency_id' => $this->agency(), 'crm' => $crm], ['user_id' => $user->id, 'told_at' => null]);

        return back()->with('message', 'We will email you the moment it is ready.');
    }

    public function email(#[CurrentUser] User $user, Request $request, Messenger $messenger, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->mine($id, $user);
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $agency = (string) $this->current->get()?->agencyName;
        $steps = array_map(fn (string $step, int $index): string => ($index + 1).'. '.$step, $steps = $connection->crm->steps($connection->code), array_keys($steps));
        $link = $connection->crm === Crm::Other && $connection->link() !== null ? ["Private link: {$connection->link()}"] : [];

        $messenger->email($input['email'], new Letter("Connect {$agency} to Social Real Estate", "Connect {$connection->crm->label()}", 'there', ["{$user->name} at {$agency} asked us to send you these steps.", ...$steps, ...$link], note: 'Please keep the code and any link inside your agency.'));
        $audit->record('feed.steps-emailed', 'agency:'.$this->agency(), after: ['crm' => $connection->crm->value]);

        return back()->with('message', "We sent the steps to {$input['email']}.");
    }

    public function check(#[CurrentUser] User $user, EagleAccount $eagle, int $id): RedirectResponse
    {
        $connection = $this->find($id, $user);
        $again = Item::query()->where(['connection_id' => $connection->id, 'status' => 'failed'])->where('created_at', '>', now()->subDays(7))->update(['status' => 'waiting', 'tries' => 0]);
        $waiting = Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting'])->count();
        RunLane::dispatch($connection->id);
        $connection->collect_from === null || Collect::dispatch($connection->id);
        CompareHomes::possible($connection, $eagle) && CompareHomes::dispatch($connection->id);

        return back()->with('message', match (true) {
            $again > 0 => "We are trying {$again} ".Str::plural('update', $again).' again now.',
            $waiting > 0 => "{$waiting} ".Str::plural('update', $waiting).' on the way. This takes a moment.',
            $connection->collect_from !== null => 'We are looking in your CRM now.',
            default => 'Everything your CRM sent is here.',
        });
    }

    public function answer(#[CurrentUser] User $user, Request $request, Answers $answers, int $id): RedirectResponse
    {
        $question = Question::query()->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $this->agency()))->findOrFail($id);
        $choices = array_map(strval(...), array_keys($answers->choices($question, $this->agency())));
        $answer = $request->validate(['answer' => ['required', 'string', Rule::in($choices)]])['answer'];
        $homes = $answers->answer($question, $this->find($question->connection_id, $user), $answer, $user);

        return back()->with('message', "Thank you. We fixed {$homes} ".Str::plural('home', $homes).' and will remember it.');
    }

    private function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }

    /** What this person may see. */
    private function find(int $id, User $user): Connection
    {
        $connection = Connection::query()->where('agency_id', $this->agency())->findOrFail($id);
        abort_unless($connection->user_id === null || $this->isMine($connection, $user), 404);

        return $connection;
    }

    /** What this person may change. */
    private function mine(int $id, User $user): Connection
    {
        $connection = $this->find($id, $user);
        abort_unless($this->isMine($connection, $user), 403);

        return $connection;
    }

    private function isMine(Connection $connection, User $user): bool
    {
        return $this->runsAgency() || ($connection->user_id === $user->id && $this->mayManage($user));
    }

    /** The owner and office staff look after every CRM of the agency. */
    private function runsAgency(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }

    private function mayManage(User $user): bool
    {
        return $this->runsAgency() || $this->features->enabled('feeds.agents', $user);
    }

    /** Whose link a new one is. Empty means the whole agency. */
    private function owner(User $user): ?int
    {
        return $this->runsAgency() ? null : $user->id;
    }
}
