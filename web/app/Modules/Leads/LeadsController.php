<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Faces;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use App\Platform\Http\Middleware\EnsureAgencyMay;
use App\Platform\Roles\CurrentRole;
use App\Platform\Settings\Settings;
use App\Platform\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The board: who asked, how far each one is, and who waits too long. */
final class LeadsController
{
    private const AI = 'You help a real estate agent or a local business in Australia answer one person who asked a question. Use only the facts given. Never invent a price, a time, a promise or an opinion about the law, a loan or the value of a home. Never guess who the person is. If the answer is not in the facts, say it will be checked. Plain, friendly English, no emojis. ';

    public function __construct(private readonly Board $board, private readonly Settings $settings, private readonly CurrentRole $current) {}

    /** What people asked on SRE. */
    public function enquiries(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, Features $features): Response
    {
        return $this->board('ask', $user, $request, $directory, $features);
    }

    /** Who the agent, the agency or a member brought. */
    public function index(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, Features $features): Response
    {
        return $this->board('own', $user, $request, $directory, $features);
    }

    private function board(string $list, User $user, Request $request, AgencyDirectory $directory, Features $features): Response
    {
        $key = $this->board->key($user);
        $stages = Board::stages($key, $list);
        $late = now()->subHours((int) $this->settings->get('leads.late-hours'));
        $ended = $stages->where('kind', '!=', 'open')->modelKeys();
        $mine = fn () => $this->board->leads($user)->where('list', $list);
        $leads = $mine()->with('stage')->whereNotIn('stage_id', $ended)->orderByDesc('created_at')->orderByDesc('id')->limit(400)->get()
            ->concat($mine()->with('stage')->whereIn('stage_id', $ended)->where('ended_at', '>', now()->subDays(60))->orderByDesc('ended_at')->limit(100)->get());
        $team = $this->board->agency() !== null && $this->board->seesAll() ? $directory->team((int) $this->board->agency()) : [];
        $month = $mine()->toBase()->where('leads.created_at', '>', now()->subDays(30))->selectRaw('count(*) as came, percentile_cont(0.5) within group (order by extract(epoch from answered_at - created_at)) as wait')->firstOrFail();
        $won = $mine()->toBase()->whereIn('stage_id', $stages->where('kind', 'won')->modelKeys())->where('ended_at', '>', now()->subDays(90))->selectRaw('count(*) as total, coalesce(sum(value), 0) as value')->firstOrFail();
        $weeks = $mine()->toBase()->where('created_at', '>=', now()->subWeeks(7)->startOfWeek())->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');

        return Inertia::render('leads/index', [
            'stages' => $stages->map(fn (Stage $one): array => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind]), 'leads' => $leads->map(fn (Lead $one): array => $this->card($one, $late, $team)), 'team' => $team, 'mayChange' => $this->board->seesAll(), 'most' => Board::MOST_STAGES,
            'list' => $list, 'mayAdd' => EnsureAgencyMay::is($this->current, $this->settings, 'leads.by-agency'), 'chats' => $features->enabled('inbox.on', $user), 'isAdvert' => str_ends_with($key, ':advert'), 'calls' => $features->enabled('leads.calls', $user), 'show' => $request->query('show') === 'late' ? 'late' : 'all', 'lateHours' => (int) $this->settings->get('leads.late-hours'),
            'numbers' => ['late' => $mine()->unanswered()->where('created_at', '<', $late)->count(), 'waiting' => $mine()->unanswered()->count(), 'came' => (int) $month->came, 'wait' => $month->wait === null ? null : (int) round((float) $month->wait / 60), 'won' => (int) $won->total, 'value' => (int) $won->value],
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => (int) ($weeks[$week] ?? 0)], range(7, 0)),
        ]);
    }

    public function show(#[CurrentUser] User $user, AiDesk $desk, AgencyDirectory $directory, Notifier $notifier, Conversations $talks, PublicHomes $homes, Faces $faces, int $id): Response
    {
        $lead = $this->board->find($user, $id);
        $notifier->seen($user->id, "lead.{$lead->id}.");
        $late = now()->subHours((int) $this->settings->get('leads.late-hours'));
        $team = $this->board->agency() !== null && $this->board->seesAll() ? $directory->team((int) $this->board->agency()) : [];

        return Inertia::render('leads/show', [
            'lead' => [...$this->card($lead, $late, $team), 'email' => $lead->email, 'message' => $lead->message, 'wants' => array_map(fn (string $one): string => app(AskTypes::class)->label($one), $lead->wants), 'reasons' => $lead->reasons, 'agreed' => $lead->agreed, 'remindOf' => $lead->remind_of, 'agentId' => $lead->agent_id, 'lostWhy' => $lead->lost_why, 'link' => $lead->kind === 'home' ? "/property/{$lead->subject_id}" : null, 'cleared' => $lead->cleared_at !== null, 'mayList' => $lead->kind === 'referral' && $lead->ended_at === null && preg_match('/^Referred (seller|investor)/', $lead->about) === 1 ? $lead->subject_id : null, 'home' => $lead->kind === 'home' ? $lead->subject_id : null, 'list' => $lead->list],
            'house' => $this->house($lead, $homes), 'broughtBy' => $lead->kind === 'home' && $lead->subject_id !== null ? app(ShareTrail::class)->broughtLead($lead->subject_id, $lead->id) : null, 'person' => $this->person($lead, $user, $faces),
            'stages' => $lead->stages()->map(fn (Stage $one): array => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind]), 'team' => $team, 'ai' => $desk->offer($user, $this->board->agency()), 'canEmail' => app(Messenger::class)->canEmail(), 'talk' => $talks->ofLead($lead->id),
            'events' => DB::table('lead_events')->leftJoin('users', 'users.id', '=', 'user_id')->where('lead_id', $lead->id)->orderByDesc('lead_events.id')->limit(100)->get(['lead_events.id', 'lead_events.kind', 'words', 'lead_events.created_at', 'users.name'])->map(fn (stdClass $one): array => ['id' => $one->id, 'kind' => $one->kind, 'words' => $one->words, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'who' => $one->name]),
        ]);
    }

    public function move(#[CurrentUser] User $user, Request $request, LeadWork $work, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        $input = $request->validate(['stage' => ['required', 'integer', Rule::in($lead->stages()->modelKeys())], 'value' => ['nullable', 'integer', 'min:0', 'max:999999999'], 'why' => ['nullable', 'string', 'max:60'], 'at' => ['nullable', 'date_format:Y-m-d\TH:i']]);
        $stage = Stage::query()->findOrFail((int) $input['stage']);
        $at = isset($input['at']) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $input['at'], $this->zone($lead)) : null;

        if ($at !== null && $at->isPast()) {
            throw ValidationException::withMessages(['at' => 'This time is over. Choose a day and a time still to come.']);
        }

        $work->move($lead, $stage, $user, isset($input['value']) ? (int) $input['value'] : null, $input['why'] ?? null);
        $at !== null && $work->inspect($lead, $at, $user);

        return back()->with('message', $at === null ? "{$lead->name} is now in {$stage->name}." : "{$lead->name} is now in {$stage->name}: {$at->format('l j F, g:i a')}.");
    }

    /** The clock of the home, or of Melbourne when there is no home. */
    private function zone(Lead $lead): string
    {
        return ($lead->kind === 'home' && $lead->subject_id !== null ? app(OpenTimes::class)->home($lead->subject_id)?->zone : null) ?? 'Australia/Melbourne';
    }

    public function note(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        $input = $request->validate(['kind' => ['required', Rule::in(['note', 'call'])], 'words' => ['nullable', 'required_if:kind,note', 'string', 'max:2000']], ['words.required_if' => 'Write a note first.']);
        $lead->note($input['kind'], $input['words'] ?? null, $user->id);
        $input['kind'] === 'call' && $lead->answered();

        return back()->with('message', $input['kind'] === 'call' ? 'Your call is written down.' : 'Saved.');
    }

    /** Their answer comes straight to the person who wrote. */
    public function email(#[CurrentUser] User $user, Request $request, Messenger $messenger, LeadWork $work, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        abort_if($lead->email === null || ! $messenger->canEmail(), 422);
        $input = $request->validate(['subject' => ['required', 'string', 'max:120'], 'words' => ['required', 'string', 'max:4000']]);
        $talk = $work->write($lead, $user, $this->board->agency(), $input['subject'], $input['words']);

        // One conversation, whichever page the agent writes from.
        if ($talk !== null) {
            return redirect()->to("/messages/{$talk}")->with('message', "Sent to {$lead->name}.");
        }

        return back()->with('message', "Sent to {$lead->name}. The answer comes to your own email.");
    }

    public function remind(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        $input = $request->validate(['at' => ['nullable', 'date', 'after:now', 'before:'.now()->addYear()->toDateString()], 'of' => ['nullable', 'string', 'max:120']], ['at.after' => 'Choose a time that is still to come.']);
        $at = isset($input['at']) ? CarbonImmutable::parse($input['at'], 'Australia/Melbourne')->utc() : null;
        $lead->update(['remind_at' => $at, 'remind_of' => $at === null ? null : ($input['of'] ?? null), 'reminded_at' => null]);
        $at !== null && $lead->note('reminder', $input['of'] ?? null, $user->id);

        return back()->with('message', $at === null ? 'The reminder is off.' : 'We will remind you.');
    }

    public function assign(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory, LeadWork $work, int $id): RedirectResponse
    {
        abort_unless($this->board->seesAll() && $this->board->agency() !== null, 403);
        $lead = $this->board->find($user, $id);
        $team = $directory->team((int) $this->board->agency());
        $to = (int) $request->validate(['agent' => ['required', 'integer', Rule::in(array_keys($team))]])['agent'];

        $work->give($lead, $to, $team[$to], $user);

        return back()->with('message', "{$team[$to]} looks after {$lead->name} now.");
    }

    /** Drafts an answer, or says in three lines what has happened. Nothing is sent by itself. */
    public function ai(#[CurrentUser] User $user, Request $request, AiDesk $desk, PublicHomes $homes, int $id): JsonResponse
    {
        $lead = $this->board->find($user, $id);
        $how = $request->validate(['how' => ['required', Rule::in(['reply', 'summary', 'call'])]])['how'];
        $home = $lead->kind === 'home' && $lead->subject_id !== null ? $homes->find($lead->subject_id) : null;
        $page = $home === null ? null : $homes->page($home->id);
        // Names, numbers and addresses of people are not needed for this, so they are not sent.
        $safe = fn (?string $words): string => (string) preg_replace(['/[^\s@]+@[^\s@]+/', '/\+?\d[\d ()-]{7,}\d/'], ['[email]', '[number]'], (string) $words);
        $facts = array_filter([
            "About: {$lead->about}", $lead->wants === [] ? null : 'They want: '.implode(', ', array_map(fn (string $one): string => app(AskTypes::class)->label($one), $lead->wants)), $lead->message === null ? null : 'Their message: '.$safe($lead->message),
            $home === null ? null : 'The home: '.implode(', ', array_filter([$home->card['price'], $home->card['statusLabel'], $home->beds ? "{$home->beds} bedrooms" : null, $home->baths ? "{$home->baths} bathrooms" : null, $home->land ? "{$home->land} square metres of land" : null])),
            ($page['visits'] ?? []) === [] ? null : 'Open times: '.implode('; ', array_map(fn (array $one): string => CarbonImmutable::parse($one['start'])->setTimezone('Australia/Melbourne')->format('l j F, g:i a'), array_slice($page['visits'], 0, 3))),
            $how === 'reply' ? 'The person who answers: '.$user->firstName() : 'What happened: '.$safe(DB::table('lead_events')->where('lead_id', $lead->id)->orderBy('id')->limit(40)->get(['kind', 'words', 'created_at'])->map(fn (stdClass $one): string => substr((string) $one->created_at, 0, 10)." {$one->kind}: {$one->words}")->implode("\n")),
        ]);
        $rules = $how === 'reply' ? 'Write the email answer in at most 90 words. Answer what they asked first, then offer one next step. Start with the text itself, without a greeting, and end without a name.' : ($how === 'call' ? 'An agent calls this person in a minute. Write 3 short lines, each on its own line: first what this person really wants, then one good question to ask, then one thing to offer. Start the lines with Wants:, Ask: and Offer:. No list marks.' : 'Say in at most 3 short lines what this person wants, what has been done and what to do next. No list marks.');
        $reply = $desk->ask($user, $this->board->agency(), ['reply' => Task::LeadReply, 'summary' => Task::LeadSummary, 'call' => Task::CallPrep][$how], self::AI.$rules, implode("\n", $facts), $how === 'reply' ? 90 : 60);

        return response()->json(['text' => $reply->text === null ? null : trim($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    /** Somebody the agent met, or who called. */
    public function store(#[CurrentUser] User $user, Request $request, AgencyDirectory $directory): RedirectResponse
    {
        $key = $this->board->key($user);
        $team = $this->board->agency() !== null && $this->board->seesAll() ? $directory->team((int) $this->board->agency()) : [];
        $input = $request->validate([
            'type' => ['required', Rule::in(Lead::TYPES)], 'name' => ['required', 'string', 'max:80'], 'email' => ['nullable', 'required_without:phone', 'email:rfc,filter', 'max:190'], 'phone' => ['nullable', 'string', 'max:20', new PhoneNumber],
            'place' => ['nullable', 'string', 'max:120'], 'money' => ['nullable', 'integer', 'min:0', 'max:999999999'], 'words' => ['nullable', 'string', 'max:2000'], 'agent' => ['nullable', 'integer', Rule::in(array_keys($team))], 'agree' => ['accepted'],
        ], ['type.required' => 'Choose what they want.', 'name.required' => 'Write their name.', 'email.required_without' => 'Give an email or a phone number.', 'agree.accepted' => 'Ask them first, then tick the box.']);
        $email = isset($input['email']) ? Str::lower($input['email']) : null;
        $phone = $input['phone'] ?? null;
        $old = $this->board->leads($user)->where(['list' => 'own', 'type' => $input['type']])->whereNull('ended_at')->whereNull('cleared_at')->where(fn ($any) => $any->when($email !== null, fn ($query) => $query->orWhere('email', $email))->when($phone !== null, fn ($query) => $query->orWhere('phone', $phone)))->first();

        if ($old !== null) {
            return redirect($old->link())->with('message', "You have {$old->name} already. Here they are.");
        }

        $about = ucfirst($input['type']).implode('', array_map(fn (string $one): string => ", {$one}", array_filter([$input['place'] ?? null, isset($input['money']) ? '$'.number_format((int) $input['money']) : null])));
        $lead = DB::transaction(function () use ($key, $input, $about, $email, $phone, $user): Lead {
            // Whoever writes someone down has spoken to them, so nobody is late.
            $lead = Lead::query()->create([
                'board' => $key, 'list' => 'own', 'type' => $input['type'], 'kind' => 'own', 'stage_id' => Board::stages($key, 'own')->firstOrFail()->id, 'about' => mb_substr($about, 0, 200), 'agent_id' => $input['agent'] ?? ($this->board->seesAll() && $this->board->agency() !== null ? null : $user->id),
                'name' => $input['name'], 'email' => $email, 'phone' => $phone, 'message' => $input['words'] ?? null, 'agreed' => "{$user->name} wrote them down, and asked them first.", 'answered_at' => now(), 'moved_at' => now(),
            ]);
            $lead->note('added', $input['words'] ?? null, $user->id);

            return $lead;
        });

        return redirect($lead->link())->with('message', "{$lead->name} is on your board.");
    }

    /** An enquiry that became real goes to the leads, with everything that was said. */
    public function turn(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $lead = $this->board->find($user, $id);
        abort_unless($lead->list === 'ask' && $lead->ended_at === null, 409);
        $type = $request->validate(['type' => ['required', Rule::in(Lead::TYPES)]], ['type.required' => 'Choose what they want.'])['type'];
        DB::transaction(function () use ($lead, $type, $user): void {
            $lead->update(['list' => 'own', 'type' => $type, 'stage_id' => Board::stages($lead->board, 'own')->firstOrFail()->id, 'moved_at' => now()]);
            $lead->note('turned', ucfirst($type), $user->id);
        });

        return redirect($lead->link())->with('message', "{$lead->name} is under Leads now.");
    }

    /** @return array<string, mixed>|null what the agent wants to see of the home while they talk */
    private function house(Lead $lead, PublicHomes $homes): ?array
    {
        $home = $lead->kind === 'home' && $lead->subject_id !== null ? $homes->find($lead->subject_id) : null;

        return $home === null ? null : ['address' => $home->card['address'], 'href' => "/property/{$home->id}", 'photo' => $home->card['photos'][0] ?? null, 'price' => $home->card['price'], 'status' => $home->card['statusLabel'], 'category' => $home->category, 'beds' => $home->beds, 'baths' => $home->baths, 'cars' => $home->cars, 'land' => $home->land, 'since' => $home->since];
    }

    /** @return array<string, mixed>|null the member who asked; null for a guest */
    private function person(Lead $lead, User $user, Faces $faces): ?array
    {
        $member = $lead->person_id === null || $lead->cleared_at !== null ? null : User::query()->whereKey($lead->person_id)->first();

        return $member === null ? null : [
            'photo' => $faces->of([$member->id])[$member->id]['photo'] ?? null, 'role' => $faces->of([$member->id])[$member->id]['label'] ?? 'Member', 'since' => $member->created_at->toIso8601String(),
            'others' => $this->board->leads($user)->where('person_id', $member->id)->whereKeyNot($lead->id)->latest('id')->limit(5)->get()->map(fn (Lead $one): array => ['id' => $one->id, 'about' => $one->about, 'link' => $one->link(), 'at' => $one->created_at->toIso8601String()]),
        ];
    }

    /** All stages at once: their names, their order, new ones, and ones that go. */
    public function stages(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->board->seesAll(), 403);
        $key = $this->board->key($user);
        $list = $request->validate(['list' => ['nullable', Rule::in(['ask', 'own'])]])['list'] ?? 'ask';
        $now = Board::stages($key, $list);
        $input = $request->validate(['stages' => ['required', 'array', 'min:3', 'max:'.Board::MOST_STAGES], 'stages.*.id' => ['nullable', 'integer', 'distinct', Rule::in($now->modelKeys())], 'stages.*.name' => ['required', 'string', 'max:30', 'distinct:ignore_case'], 'stages.*.kind' => ['required', Rule::in(['open', 'won', 'lost'])]], ['stages.*.name.required' => 'Every stage needs a name.', 'stages.*.name.distinct' => 'Two stages have the same name.'])['stages'];
        $kinds = array_count_values(array_column($input, 'kind'));

        if (($kinds['won'] ?? 0) !== 1 || ($kinds['lost'] ?? 0) !== 1 || $input[0]['kind'] !== 'open') {
            throw ValidationException::withMessages(['stages' => 'Keep one stage for won and one for lost, and start with an open one.']);
        }

        DB::transaction(function () use ($key, $list, $now, $input): void {
            $kept = [];

            foreach ($input as $at => $one) {
                $stage = isset($one['id']) ? $now->firstWhere('id', (int) $one['id']) : null;
                // What won and lost mean stays, whatever they are called.
                $kept[] = $stage === null ? Stage::query()->create(['board' => $key, 'list' => $list, 'name' => $one['name'], 'kind' => $one['kind'], 'position' => $at])->id : (int) tap($stage)->update(['name' => $one['name'], 'position' => $at])->id;
            }

            $gone = $now->whereNotIn('id', $kept);

            if ($gone->contains(fn (Stage $one): bool => $one->kind !== 'open')) {
                throw ValidationException::withMessages(['stages' => 'The stages for won and lost must stay.']);
            }

            // People in a stage that goes are moved to the first one, so nobody is lost.
            Lead::query()->whereIn('stage_id', $gone->modelKeys())->update(['stage_id' => $kept[0]]);
            Stage::query()->whereKey($gone->modelKeys())->delete();
        });

        return back()->with('message', 'Your stages are saved.');
    }

    /**
     * @param  array<int, string>  $team
     * @return array<string, mixed>
     */
    private function card(Lead $one, CarbonImmutable $late, array $team): array
    {
        $waiting = $one->answered_at === null && $one->ended_at === null;

        return [
            'id' => $one->id, 'link' => $one->link(), 'type' => $one->type, 'stage' => $one->stage_id, 'kind' => $one->kind, 'name' => $one->name, 'about' => $one->about, 'phone' => $one->phone, 'heat' => $one->heat(), 'score' => $one->score, 'why' => array_last($one->reasons), 'at' => $one->created_at->toIso8601String(), 'waiting' => $waiting, 'late' => $waiting && $one->created_at->lt($late),
            'value' => $one->value, 'remindAt' => $one->reminded_at === null ? $one->remind_at?->toIso8601String() : null, 'agent' => $one->agent_id === null ? null : ($team[$one->agent_id] ?? null),
        ];
    }
}
