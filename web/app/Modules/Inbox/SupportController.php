<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\AuditEntry;
use App\Platform\Features\Features;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The help desk of SRE: who waits, everything about them on one page, and an answer. */
final class SupportController
{
    public function __construct(private readonly Bubbles $bubbles) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        $show = in_array($request->query('show'), ['mine', 'answered', 'done'], true) ? $request->query('show') : 'waiting';
        $all = fn (): Builder => Thread::query()->where('kind', 'support');
        $rows = $all()->when($show === 'done', fn (Builder $query) => $query->whereNotNull('closed_at')->orderByDesc('closed_at'), fn (Builder $query) => $query->whereNull('closed_at'))
            ->when($show === 'waiting', fn (Builder $query) => $query->whereNotNull('waits_since')->orderBy('due_at'))->when($show === 'answered', fn (Builder $query) => $query->whereNull('waits_since')->orderByDesc('last_at'))->when($show === 'mine', fn (Builder $query) => $query->where('staff_id', $user->id)->orderByRaw('waits_since is null')->orderBy('due_at'))
            ->orderByDesc('id')->simplePaginate(30)->withQueryString();
        $month = $all()->toBase()->where('created_at', '>', now()->subDays(30))->selectRaw('count(*) as total, percentile_cont(0.5) within group (order by first_answer) as wait, count(*) filter (where helped) as good, count(*) filter (where helped is not null) as told')->firstOrFail();
        $days = $all()->toBase()->where('created_at', '>=', today()->subDays(13))->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $topics = $all()->toBase()->where('created_at', '>', now()->subDays(30))->selectRaw('topic, count(*) as total')->groupBy('topic')->pluck('total', 'topic');
        $staff = User::query()->whereKey(array_filter(array_map(fn (Thread $one): ?int => $one->staff_id, $rows->items())))->pluck('name', 'id');

        return Inertia::render('inbox/desk', [
            'show' => $show, 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(), 'reports' => DB::table('thread_reports')->whereNull('decided_at')->count(),
            'tickets' => array_map(fn (Thread $one): array => ['id' => $one->id, 'name' => $one->name, 'about' => $one->about, 'words' => $one->last_words, 'topic' => Topic::tryFrom($one->topic)?->label(), 'isUrgent' => Topic::tryFrom($one->topic)?->isUrgent() ?? false, 'dueAt' => $one->due_at?->toIso8601String(), 'isLate' => $one->due_at?->isPast() ?? false, 'at' => $one->last_at->toIso8601String(), 'staff' => $one->staff_id === null ? null : ($staff[$one->staff_id] ?? null), 'helped' => $one->helped], $rows->items()),
            'numbers' => ['waiting' => $all()->whereNotNull('waits_since')->whereNull('closed_at')->count(), 'late' => $all()->whereNull('closed_at')->where('due_at', '<', now())->count(), 'came' => (int) $month->total, 'wait' => $month->wait === null ? null : (int) round((float) $month->wait / 60), 'good' => (int) $month->told === 0 ? null : (int) round(100 * (int) $month->good / (int) $month->told)],
            'days' => array_map(fn (int $ago): array => ['at' => $day = today()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'topics' => array_map(fn (Topic $one): array => ['label' => $one->label(), 'value' => (int) ($topics[$one->value] ?? 0)], Topic::cases()),
        ]);
    }

    /** Everything we know is beside the question, so nobody is asked twice. */
    public function show(#[CurrentUser] User $user, RoleSource $roles, Notifier $notifier, Features $features, int $id): Response
    {
        $thread = $this->find($id);
        $notifier->seen($user->id, "ticket.{$thread->id}.");
        $person = User::query()->whereKey(array_key_first($thread->people()))->first();
        $earlier = Thread::query()->where('kind', 'support')->whereKeyNot($thread->id)->where(fn (Builder $any) => $any->when($thread->guest_email !== null, fn (Builder $query) => $query->orWhere('guest_email', $thread->guest_email))->when($person !== null, fn (Builder $query) => $query->orWhereExists(fn ($people) => $people->from('thread_people')->whereColumn('thread_id', 'threads.id')->where('user_id', $person?->id))))->when($thread->guest_email === null && $person === null, fn (Builder $query) => $query->whereRaw('false'))->orderByDesc('id')->limit(8)->get();

        return Inertia::render('inbox/ticket', [
            'ticket' => ['id' => $thread->id, 'name' => $thread->name, 'about' => $thread->about, 'topic' => $thread->topic, 'isUrgent' => Topic::tryFrom($thread->topic)?->isUrgent() ?? false, 'dueAt' => $thread->due_at?->toIso8601String(), 'isLate' => $thread->due_at?->isPast() ?? false, 'isClosed' => $thread->closed_at !== null, 'staffId' => $thread->staff_id, 'helped' => $thread->helped, 'at' => $thread->created_at->toIso8601String(), ...$this->bubbles->of($thread, $user, Side::Support, $this->file(...)), 'seenTo' => $person === null ? 0 : ($thread->people()[$person->id]['read'] ?? 0)],
            'person' => ['id' => $person?->id, 'email' => $person->email ?? $thread->guest_email, 'phone' => $person?->phone, 'joinedAt' => $person?->created_at->toIso8601String(), 'seenAt' => $person?->last_seen_at?->toIso8601String(), 'roles' => $person === null ? [] : array_map(fn (RoleContext $one): array => ['label' => $one->label(), 'agency' => $one->agencyName, 'status' => $one->status], $roles->all($person))],
            'earlier' => $earlier->map(fn (Thread $one): array => ['id' => $one->id, 'about' => $one->about, 'at' => $one->created_at->toIso8601String(), 'isClosed' => $one->closed_at !== null]),
            'did' => $person === null ? [] : AuditEntry::query()->where('user_id', $person->id)->where('action', '!=', 'person.signed-in')->latest('id')->limit(8)->get()->map(fn (AuditEntry $one): array => ['id' => $one->id, 'action' => $one->action, 'subject' => $one->subject, 'at' => $one->created_at->toIso8601String()]),
            'staff' => User::query()->where('is_staff', true)->orderBy('name')->pluck('name', 'id'), 'topics' => HelpController::topics(), 'hasAi' => $features->enabled('assistant.tools', $user),
            'articles' => HelpArticle::matching("{$thread->about} {$thread->last_words}", 3)->map(fn (HelpArticle $one): array => ['title' => $one->title, 'link' => url("/help/{$one->slug}")]),
        ]);
    }

    public function news(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $thread = $this->find($id);

        return response()->json([...$this->bubbles->of($thread, $user, Side::Support, $this->file(...), $request->integer('after'), $request->has('before') ? $request->integer('before') : null), 'seenTo' => max([0, ...array_column($thread->people(), 'read')]), 'isClosed' => $thread->closed_at !== null, 'isBlocked' => false]);
    }

    public function send(#[CurrentUser] User $user, Request $request, Post $post, PrivateFiles $files, int $id): JsonResponse
    {
        $thread = $this->find($id);
        $input = InboxController::check($request);
        $isNote = $request->boolean('note');
        $message = $post->write($thread, $isNote ? Side::Note : Side::Support, $user, $input['words'] ?? null, $input['key'], $files->read($input['files'] ?? []));
        // Whoever answers first looks after it.
        $isNote || $thread->staff_id !== null || $thread->update(['staff_id' => $user->id]);

        return response()->json($this->bubbles->of($thread, $user, Side::Support, $this->file(...), $message->id - 1));
    }

    public function change(#[CurrentUser] User $user, Request $request, Post $post, Notifier $notifier, int $id): RedirectResponse
    {
        $thread = $this->find($id);
        $input = $request->validate(['staff' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('is_staff', true)], 'topic' => ['sometimes', Rule::in(array_column(Topic::cases(), 'value'))], 'done' => ['sometimes', 'boolean']]);
        isset($input['topic']) && $thread->update(['topic' => $input['topic']]);

        if (array_key_exists('staff', $input) && $thread->staff_id !== ($input['staff'] === null ? null : (int) $input['staff'])) {
            $thread->update(['staff_id' => $input['staff']]);
            $to = $input['staff'] === null || (int) $input['staff'] === $user->id ? null : User::query()->whereKey((int) $input['staff'])->first();
            $to === null || $notifier->tell($to, new Alert(AlertKind::Support, "ticket.{$thread->id}.given.".now()->timestamp, "{$user->firstName()} gave you a help request", $thread->about, "/admin/support/{$thread->id}"));
        }

        if (isset($input['done'])) {
            $thread->update($input['done'] ? ['closed_at' => now(), 'waits_since' => null, 'due_at' => null] : ['closed_at' => null]);
            $input['done'] && $post->write($thread, Side::Event, null, 'SRE Support marked this as done. Did it help?', 'done.'.now()->timestamp);
        }

        return back()->with('message', 'Saved.');
    }

    /** SRE pays for this one. It may use only our own help pages. */
    public function draft(AiDesk $desk, int $id): JsonResponse
    {
        $thread = $this->find($id);
        $said = $thread->messages()->whereNotNull('words')->whereIn('side', ['asker', 'support'])->orderByDesc('id')->limit(8)->get()->reverse()->map(fn (Message $one): string => ($one->side === Side::Asker ? 'Person: ' : 'SRE: ').InboxController::safe((string) $one->words))->implode("\n");
        $help = HelpArticle::matching("{$thread->about} {$said}", 3)->map(fn (HelpArticle $one): string => "## {$one->title}\n{$one->body}")->implode("\n\n");
        $text = $desk->free(Task::SupportReply, 'You help the support team of Social Real Estate, a property site in Australia, answer one person. Use only the help pages given. If they do not answer the question, say that a person will check it, and ask for the one detail that is missing. Never promise money, a date or a decision. At most 90 words, plain friendly English, no greeting and no name at the end.', "Question: {$thread->about}\n{$said}\n\nHelp pages:\n{$help}", 100);

        return response()->json(['text' => $text === null ? null : trim($text), 'left' => null, 'problem' => $text === null ? 'The AI has no answer now. Please write it yourself.' : null]);
    }

    public function file(int $id): string
    {
        return "/messages/files/{$id}";
    }

    private function find(int $id): Thread
    {
        return Thread::query()->where('kind', 'support')->whereKey($id)->firstOrFail();
    }
}
