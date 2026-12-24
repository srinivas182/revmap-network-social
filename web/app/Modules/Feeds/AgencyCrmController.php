<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agency's own page: connect a CRM, answer its questions, and see that all is well. */
final class AgencyCrmController
{
    public function __construct(private readonly CurrentRole $current, private readonly Features $features) {}

    public function index(#[CurrentUser] User $user, AgencyListings $listings, Answers $answers): Response
    {
        $agency = $this->agency();
        $connections = Connection::query()->where('agency_id', $agency)->orderByDesc('is_on')->latest('id')->get();
        $ids = $connections->pluck('id');
        $busy = Item::query()->toBase()->whereIn('connection_id', $ids)->where('created_at', '>', now()->subDays(7))->selectRaw("connection_id, count(*) filter (where status = 'waiting') as waiting, count(*) filter (where status = 'failed') as failed")->groupBy('connection_id')->get()->keyBy('connection_id');
        $days = Item::query()->toBase()->whereIn('connection_id', $ids)->whereIn('status', ['new', 'changed'])->where('created_at', '>', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $homes = DB::table('feed_question_listings')->join('feed_questions', 'feed_questions.id', '=', 'question_id')->whereIn('connection_id', $ids)->selectRaw('question_id, count(*) as total')->groupBy('question_id')->pluck('total', 'question_id');
        $questions = Question::query()->whereIn('connection_id', $ids)->whereIn('id', $homes->keys())->orderByRaw('answer is not null')->orderBy('id')->limit(100)->get();

        return Inertia::render('feeds/crm', [
            'crms' => array_map(fn (Crm $one): array => ['key' => $one->value, 'label' => $one->label(), 'open' => $this->features->enabled($one->switch(), $user)], Crm::cases()),
            'wishes' => Wish::query()->where('agency_id', $agency)->whereNull('told_at')->pluck('crm')->map(fn (Crm $one): string => $one->value),
            'connections' => $connections->map(fn (Connection $one): array => [
                'id' => $one->id, 'crm' => $one->crm->label(), 'code' => $one->code, 'on' => $one->is_on, 'steps' => $one->crm->steps($one->code),
                'link' => $this->mayManage() && $one->crm === Crm::Other ? $one->link() : null, 'message' => $one->crm->message($one->code, (string) $this->current->get()?->agencyName),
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
            'mayManage' => $this->mayManage(), 'mayConnect' => $this->mayManage() && ($this->current->get()->approved ?? false), 'canEmail' => app(Messenger::class)->canEmail(),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        $this->mustManage();
        $crm = Crm::from($request->validate(['crm' => ['required', Rule::enum(Crm::class)]])['crm']);
        abort_unless($this->features->enabled($crm->switch(), $user), 422, 'This CRM is not open yet.');

        DB::transaction(function () use ($crm, $audit): void {
            // Two presses must not make two links.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["feeds.connect.{$this->agency()}"]);

            if (Connection::query()->where(['agency_id' => $this->agency(), 'crm' => $crm->value])->doesntExist()) {
                $connection = Connection::query()->create(['agency_id' => $this->agency(), 'crm' => $crm, 'code' => Connection::newCode(), 'asked_at' => $crm->weAsk() ? now() : null]);
                $connection->newLink();
                $audit->record('feed.added', 'agency:'.$this->agency(), after: ['crm' => $crm->value, 'code' => $connection->code, 'by' => 'agency']);
            }
        });

        return redirect('/crm');
    }

    /** Only before the first listing: after that, a new CRM would bring every home a second time. */
    public function destroy(Audit $audit, int $id): RedirectResponse
    {
        $this->mustManage();
        $connection = $this->find($id);
        abort_if($connection->first_received_at !== null, 422, 'Listings have already come. Ask us to move you to another CRM.');
        $connection->delete();
        $audit->record('feed.removed', 'agency:'.$this->agency(), before: ['crm' => $connection->crm->value, 'code' => $connection->code]);

        return redirect('/crm');
    }

    public function wish(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $this->mustManage();
        $crm = $request->validate(['crm' => ['required', Rule::enum(Crm::class)]])['crm'];
        Wish::query()->updateOrCreate(['agency_id' => $this->agency(), 'crm' => $crm], ['user_id' => $user->id, 'told_at' => null]);

        return back()->with('message', 'We will email you the moment it is ready.');
    }

    public function email(#[CurrentUser] User $user, Request $request, Messenger $messenger, Audit $audit, int $id): RedirectResponse
    {
        $this->mustManage();
        $connection = $this->find($id);
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $agency = (string) $this->current->get()?->agencyName;
        $steps = array_map(fn (string $step, int $index): string => ($index + 1).'. '.$step, $steps = $connection->crm->steps($connection->code), array_keys($steps));
        $link = $connection->crm === Crm::Other && $connection->link() !== null ? ["Private link: {$connection->link()}"] : [];

        $messenger->email($input['email'], new Letter("Connect {$agency} to Social Real Estate", "Connect {$connection->crm->label()}", 'there', ["{$user->name} at {$agency} asked us to send you these steps.", ...$steps, ...$link], note: 'Please keep the code and any link inside your agency.'));
        $audit->record('feed.steps-emailed', 'agency:'.$this->agency(), after: ['crm' => $connection->crm->value]);

        return back()->with('message', "We sent the steps to {$input['email']}.");
    }

    public function check(EagleAccount $eagle, int $id): RedirectResponse
    {
        $connection = $this->find($id);
        $again = Item::query()->where(['connection_id' => $connection->id, 'status' => 'failed'])->where('created_at', '>', now()->subDays(7))->update(['status' => 'waiting', 'tries' => 0]);
        $waiting = Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting'])->count();
        RunLane::dispatch($connection->id);
        CompareHomes::possible($connection, $eagle) && CompareHomes::dispatch($connection->id);

        return back()->with('message', match (true) {
            $again > 0 => "We are trying {$again} ".Str::plural('update', $again).' again now.',
            $waiting > 0 => "{$waiting} ".Str::plural('update', $waiting).' on the way. This takes a moment.',
            default => 'Everything your CRM sent is here.',
        });
    }

    public function answer(#[CurrentUser] User $user, Request $request, Answers $answers, int $id): RedirectResponse
    {
        $question = Question::query()->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $this->agency()))->findOrFail($id);
        $choices = array_map(strval(...), array_keys($answers->choices($question, $this->agency())));
        $answer = $request->validate(['answer' => ['required', 'string', Rule::in($choices)]])['answer'];
        $homes = $answers->answer($question, $this->find($question->connection_id), $answer, $user);

        return back()->with('message', "Thank you. We fixed {$homes} ".Str::plural('home', $homes).' and will remember it.');
    }

    private function agency(): int
    {
        return $this->current->get()->agencyId ?? abort(404);
    }

    private function find(int $id): Connection
    {
        return Connection::query()->where('agency_id', $this->agency())->findOrFail($id);
    }

    /** An agent sees the feed and answers. The owner and office staff connect it. */
    private function mayManage(): bool
    {
        return in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }

    private function mustManage(): void
    {
        abort_unless($this->mayManage(), 403);
    }
}
