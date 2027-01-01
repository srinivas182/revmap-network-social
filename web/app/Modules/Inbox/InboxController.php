<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\StaffArea;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One inbox: chats with agents and buyers, questions from the site, answers by email, and help from SRE. */
final class InboxController
{
    public function __construct(private readonly Door $door, private readonly Bubbles $bubbles, private readonly CurrentRole $current) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $this->claim($user);

        return Inertia::render('inbox/index', [...$this->list($user, $request, $this->splits() ? false : null), 'thread' => null]);
    }

    /** What people ask about homes, agents and adverts. The chats between members stay under Messages. */
    public function enquiries(#[CurrentUser] User $user, Request $request): Response
    {
        $this->claim($user);

        return Inertia::render('inbox/index', [...$this->list($user, $request, true), 'thread' => null]);
    }

    /** Who gets enquiries has a page for them, and so has a member who asked. */
    private function splits(): bool
    {
        $role = $this->current->get()?->role;

        return $role !== null && in_array($role, [...InboxModule::ASKED, ...InboxModule::ASK], true);
    }

    private function asks(): bool
    {
        return in_array($this->current->get()?->role, InboxModule::ASK, true);
    }

    public function show(#[CurrentUser] User $user, Request $request, Post $post, Replies $replies, AiDesk $desk, Features $features, int $id): Response
    {
        $this->claim($user);
        [$thread, $side] = $this->door->open($user, $id);
        $read = array_filter($thread->people(), fn (array $one): bool => ! in_array($one['side'], [$side->value, 'owner'], true));
        $post->seen($thread, $user);
        $agency = $this->current->get()?->agencyId;
        // Ready answers and AI drafts are for customers, not for two members who talk.
        $isAgent = $side === Side::Agent && ! $thread->isPersonal();

        return Inertia::render('inbox/index', [
            ...$this->list($user, $request, $this->splits() ? $side === ($this->asks() ? Side::Asker : Side::Agent) && $thread->isEnquiry() : null),
            'thread' => [
                'id' => $thread->id, 'kind' => $thread->kind, 'side' => $side->value, 'name' => $this->title($thread, $side), 'about' => $thread->about, 'isClosed' => $thread->closed_at !== null, 'isBlocked' => $thread->is_blocked, 'hasEnded' => $thread->hasEnded(), 'dueAt' => $thread->isSupport() && $thread->waits_since !== null ? $thread->due_at?->toIso8601String() : null, 'helped' => $thread->helped,
                'home' => $thread->topic === 'home' && $thread->subject_id !== null ? "/property/{$thread->subject_id}" : null, 'lead' => $isAgent && $thread->lead_id !== null && $features->enabled('leads.on', $user) ? "/leads/{$thread->lead_id}" : null, 'guest' => $isAgent ? $thread->guest_email : null, 'canBlock' => ! $thread->isSupport(), 'waitsForAnswer' => $thread->waitsForAnswer($side),
                ...$this->bubbles->of($thread, $user, $side, $this->file(...)), 'seenTo' => $read === [] ? 0 : max(array_column($read, 'read')),
            ],
            'isWork' => $isAgent, 'replies' => $isAgent ? $replies->ready($user, $agency, $thread) : [], 'ai' => $isAgent ? $desk->offer($user, $agency) : null,
        ]);
    }

    /** What came after the last message the page has. Asked when the live line says so, or every few seconds without it. */
    public function news(#[CurrentUser] User $user, Request $request, Post $post, int $id): JsonResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        $input = $request->validate(['after' => ['nullable', 'integer', 'min:0'], 'before' => ['nullable', 'integer', 'min:1'], 'look' => ['nullable', 'boolean']]);
        // A page in a tab nobody looks at has not read anything.
        ($input['look'] ?? false) && $post->seen($thread, $user);
        $read = array_filter($thread->people(), fn (array $one): bool => ! in_array($one['side'], [$side->value, 'owner'], true));

        return response()->json([...$this->bubbles->of($thread, $user, $side, $this->file(...), (int) ($input['after'] ?? 0), isset($input['before']) ? (int) $input['before'] : null), 'seenTo' => $read === [] ? 0 : max(array_column($read, 'read')), 'isClosed' => $thread->closed_at !== null, 'isBlocked' => $thread->is_blocked]);
    }

    public function send(#[CurrentUser] User $user, Request $request, Post $post, PrivateFiles $files, int $id): JsonResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        abort_if($side === Side::Owner, 403, 'You can read this chat. Your agent answers.');
        $input = self::check($request);
        abort_if($thread->is_blocked, 422, 'This conversation is blocked.');
        abort_if($thread->waitsForAnswer($side), 422, 'You sent your first message. You can write more when they answer.');
        abort_if(! $thread->isSupport() && DB::table('thread_stops')->where('user_id', $user->id)->exists(), 422, 'You cannot write to others now. Ask SRE Support why.');
        // The owner who answers takes part from now on.
        $side === Side::Agent && $thread->join($user->id, Side::Agent);
        $isFirst = $side === Side::Agent && $thread->closed_at !== null;
        $message = $post->write($thread, $side, $user, $input['words'] ?? null, $input['key'], $files->read($input['files'] ?? []));
        $isFirst && $thread->update(['closed_at' => null]);
        isset($input['reply']) && SavedReply::query()->whereKey((int) $input['reply'])->where(fn (Builder $any) => $any->where('user_id', $user->id)->orWhere('agency_id', $this->current->get()?->agencyId))->increment('used');

        return response()->json($this->bubbles->of($thread, $user, $side, $this->file(...), $message->id - 1));
    }

    public function file(int $id): string
    {
        return "/messages/files/{$id}";
    }

    public function download(#[CurrentUser] User $user, PrivateFiles $files, int $id): HttpResponse
    {
        $file = MessageFile::query()->with('message')->whereKey($id)->firstOrFail();

        // SRE opens files of help requests, and of a message that someone reported.
        if (! ($user->is_staff && $this->mayStaffSee($file->message))) {
            $this->door->open($user, $file->message->thread_id);
            abort_if($file->message->removed_at !== null, 404);
        }

        return $files->open($file);
    }

    public function done(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        abort_if($side === Side::Owner, 403, 'You can read this chat. Your agent answers.');
        $input = $request->validate(['done' => ['required', 'boolean'], 'helped' => ['nullable', 'boolean']]);
        // Only the person who asked for help says whether it helped.
        $helped = $thread->isSupport() && $side === Side::Asker && isset($input['helped']) ? (bool) $input['helped'] : $thread->helped;
        $isDone = (bool) $input['done'] && $helped !== false;
        $thread->update(['closed_at' => $isDone ? now() : null, 'helped' => $helped, 'waits_since' => $isDone ? null : ($helped === false ? now() : $thread->waits_since), 'due_at' => $isDone ? null : ($helped === false ? now()->addHours(4) : $thread->due_at)]);

        return back()->with('message', $helped === false ? 'Sorry about that. We look at it again now.' : ($isDone ? 'Moved to Done.' : 'It is open again.'));
    }

    public function block(#[CurrentUser] User $user, Request $request, Post $post, int $id): RedirectResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        abort_if($side === Side::Owner, 403, 'You can read this chat. Your agent answers.');
        abort_if($thread->isSupport(), 422);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $others = array_keys(array_filter($thread->people(), fn (array $one): bool => ! in_array($one['side'], [$side->value, 'owner'], true)));

        DB::transaction(function () use ($thread, $user, $others, $on): void {
            foreach ($others as $other) {
                $on ? DB::table('thread_blocks')->insertOrIgnore(['user_id' => $user->id, 'blocked_id' => $other, 'created_at' => now()]) : DB::table('thread_blocks')->where(['user_id' => $user->id, 'blocked_id' => $other])->delete();
            }

            // Someone else's block stays until they lift it themselves.
            $stays = ! $on && $others !== [] && DB::table('thread_blocks')->whereIn('user_id', $others)->where('blocked_id', $user->id)->exists();
            $thread->update(['is_blocked' => $on || $stays, 'closed_at' => $on ? now() : $thread->closed_at, 'waits_since' => $on ? null : $thread->waits_since]);
        });

        return back()->with('message', $on ? 'Blocked. No new messages can come or go here.' : 'You can write to each other again.');
    }

    public function report(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        abort_if($side === Side::Owner, 403, 'You can read this chat. Your agent answers.');
        $input = $request->validate(['message' => ['required', 'integer'], 'why' => ['required', Rule::in(array_keys(ReportsController::WHY))], 'words' => ['nullable', 'string', 'max:500']], ['why.required' => 'Choose what is wrong.']);
        $message = $thread->messages()->whereKey((int) $input['message'])->whereNotIn('side', [$side->value, Side::Note->value, Side::Event->value])->firstOrFail();
        DB::table('thread_reports')->insertOrIgnore(['message_id' => $message->id, 'user_id' => $user->id, 'why' => $input['why'], 'words' => $input['words'] ?? null, 'created_at' => now()]);

        return back()->with('message', 'Thank you. SRE reads it, and does not say who reported it.');
    }

    /** Drafts an answer from what was said here. Nothing is sent by itself. */
    public function draft(#[CurrentUser] User $user, AiDesk $desk, PublicHomes $homes, OpenTimes $times, int $id): JsonResponse
    {
        [$thread, $side] = $this->door->open($user, $id);
        abort_if($side !== Side::Agent || $thread->isPersonal(), 404);
        $home = $thread->topic === 'home' && $thread->subject_id !== null ? $homes->find($thread->subject_id) : null;
        $next = $home === null ? [] : array_slice($times->next($home->id), 0, 3);
        $said = $thread->messages()->whereNotNull('words')->whereNull('removed_at')->whereIn('side', ['asker', 'agent'])->orderByDesc('id')->limit(10)->get()->reverse()->map(fn (Message $one): string => ($one->side === Side::Asker ? 'Customer: ' : 'You: ').self::safe((string) $one->words))->implode("\n");
        $facts = implode("\n", array_filter([
            "About: {$thread->about}", $home === null ? null : 'The home: '.implode(', ', array_filter([$home->card['price'], $home->card['statusLabel'], $home->beds ? "{$home->beds} bedrooms" : null, $home->baths ? "{$home->baths} bathrooms" : null, $home->cars ? "{$home->cars} car spaces" : null, $home->land ? "{$home->land} square metres of land" : null])),
            $next === [] ? null : 'Open times: '.implode('; ', array_map(fn (OpenTime $one): string => $one->start->setTimezone($one->home->zone)->format('l j F, g:i a'), $next)), "What was said:\n{$said}",
        ]));
        $reply = $desk->ask($user, $this->current->get()?->agencyId, Task::LeadReply, 'You help a real estate agent or a local business in Australia answer one person in a chat. Use only the facts given. Never invent a price, a time, a promise or an opinion about the law, a loan or the value of a home. If the answer is not in the facts, say you will check it. Answer the last question first, then offer one next step. At most 60 words, plain friendly English, no emojis, no greeting and no name at the end.', $facts, 70);

        return response()->json(['text' => $reply->text === null ? null : trim($reply->text), 'left' => $reply->left, 'problem' => $reply->problem()]);
    }

    /** Names, numbers and addresses of people are not needed for a draft, so they are not sent. */
    public static function safe(string $words): string
    {
        return (string) preg_replace(['/[^\s@]+@[^\s@]+/', '/\+?\d[\d ()-]{7,}\d/'], ['[email]', '[number]'], $words);
    }

    /** @return array{words?: string|null, key: string, files?: list<UploadedFile>, reply?: int|string|null} */
    public static function check(Request $request): array
    {
        /** @var array{words?: string|null, key: string, files?: list<UploadedFile>, reply?: int|string|null} */
        return $request->validate(['words' => ['nullable', 'required_without:files', 'string', 'max:4000'], 'key' => ['required', 'string', 'min:8', 'max:60', 'regex:/^[A-Za-z0-9-]+$/'], 'files' => ['array', 'max:5'], 'files.*' => PrivateFiles::RULES, 'reply' => ['nullable', 'integer']], ['words.required_without' => 'Write something first.', 'files.max' => 'Send up to 5 files at a time.', 'files.*.max' => 'Each file can be up to 10 MB.', 'files.*.mimes' => 'Only photos and PDF files can be sent.']);
    }

    /** @return array<string, mixed> */
    private function list(User $user, Request $request, ?bool $isAsked): array
    {
        $show = in_array($request->query('show'), ['waiting', 'done'], true) ? $request->query('show') : 'open';
        $search = trim((string) $request->string('search')->limit(60, ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = $this->door->threads($user)->leftJoin('thread_people as me', fn ($join) => $join->on('me.thread_id', '=', 'threads.id')->where('me.user_id', $user->id))
            ->when($isAsked !== null, function (Builder $query) use ($isAsked): void {
                $enquiry = fn (Builder $one): Builder => $one->where('threads.kind', 'chat')->where('threads.topic', '<>', Thread::PERSON)->where('threads.topic', '<>', Thread::STAY)->where(fn (Builder $any) => $this->asks() ? $any->where('me.side', 'asker') : $any->whereNull('me.side')->orWhere('me.side', 'agent'));
                $isAsked ? $query->where($enquiry) : $query->whereNot($enquiry);
            })
            ->when($show === 'done', fn (Builder $query) => $query->whereNotNull('closed_at'), fn (Builder $query) => $search === '' ? $query->whereNull('closed_at') : $query)
            ->when($show === 'waiting', fn (Builder $query) => $query->whereNotNull('waits_since')->where('kind', 'chat')->where(fn (Builder $any) => $any->whereNull('me.side')->orWhere('me.side', 'agent')))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('about', $like)->orWhereLike('name', $like)->orWhereExists(fn ($said) => $said->from('thread_messages')->whereColumn('thread_id', 'threads.id')->whereNull('removed_at')->where('side', '!=', 'note')->whereLike('words', $like))))
            ->orderByDesc('last_at')->orderByDesc('threads.id')->limit(61)->get(['threads.*', 'me.side as my_side', 'me.read_to as my_read']);
        $agents = DB::table('thread_people')->join('users', 'users.id', '=', 'user_id')->whereIn('thread_id', $rows->modelKeys())->where('side', 'agent')->orderBy('user_id')->get(['thread_id', 'users.name'])->groupBy('thread_id');

        return [
            'area' => $isAsked === true ? 'enquiries' : 'messages', 'show' => $show, 'search' => $search, 'hasMore' => $rows->count() > 60, 'isOpen' => DB::table('chat_closed')->where('user_id', $user->id)->doesntExist(), 'to' => $request->integer('to') ?: null,
            'roles' => array_map(fn (Role $one): array => ['key' => $one->value, 'label' => $one->label()], [Role::Agent, Role::Agency, Role::BuyersAgent, Role::PropertyManager, Role::Buyer, Role::Seller, Role::Socialiser, Role::Community, Role::Advertiser]),
            'threads' => $rows->take(60)->map(function (Thread $one) use ($agents): array {
                $mine = $one->getAttribute('my_side') ?? 'agent';
                $names = $agents->get($one->id)?->pluck('name')->all() ?? [];

                return [
                    'id' => $one->id, 'kind' => $one->kind, 'name' => $one->isSupport() ? 'SRE Support' : match ($mine) {
                        'asker' => $names[0] ?? 'Agent', 'owner' => Str::before($one->name, ' '), default => $one->name
                    }, 'about' => $one->about, 'words' => $one->last_words, 'isOurs' => $one->last_side === $mine, 'at' => $one->last_at->toIso8601String(),
                    'isNew' => $one->getAttribute('my_side') !== null && $one->last_id > (int) $one->getAttribute('my_read') && $one->last_side !== $mine, 'waits' => $mine === 'agent' && $one->kind === 'chat' && $one->waits_since !== null && $one->closed_at === null ? $one->waits_since->toIso8601String() : null, 'isGuest' => $mine === 'agent' && $one->guest_email !== null, 'with' => $mine === 'agent' && $one->getAttribute('my_side') === null ? ($names[0] ?? null) : null,
                ];
            }),
        ];
    }

    private function title(Thread $thread, Side $side): string
    {
        return match (true) {
            $thread->isSupport() => 'SRE Support',
            $side === Side::Asker => (string) (User::query()->whereKey(array_key_first(array_filter($thread->people(), fn (array $one): bool => $one['side'] === 'agent')))->value('name') ?? 'Agent'),
            $side === Side::Owner => Str::before($thread->name, ' '),
            default => $thread->name,
        };
    }

    /** Questions someone sent before they had an account are theirs, once the email is proved. */
    private function claim(User $user): void
    {
        if ($user->email_verified_at === null) {
            return;
        }

        foreach (Thread::query()->where('guest_email', $user->email)->limit(50)->get() as $thread) {
            if (! isset($thread->people()[$user->id])) {
                $thread->join($user->id, Side::Asker);
                $thread->update(['guest_email' => null, 'guest_due_at' => null]);
            }
        }
    }

    private function mayStaffSee(Message $message): bool
    {
        return $this->current->get()?->can(StaffArea::Support) === true && ($message->thread->isSupport() || DB::table('thread_reports')->where('message_id', $message->id)->exists());
    }
}
