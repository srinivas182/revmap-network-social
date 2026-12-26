<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Leads\Contracts\CallLeads;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Roles\CurrentRole;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** How Ask SRE helps one person: chats, calls and sales, and the questions only they can answer. */
final class MyAssistantController
{
    private const DAYS = 30;

    public function __construct(private readonly CurrentRole $current, private readonly PublicPeople $people, private readonly PublicHomes $homes, private readonly ShareTrail $trail, private readonly CallLeads $leads, private readonly Booker $booker) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $role = $this->current->get();
        $mine = Mine::of($user, $role);
        $since = now()->subDays(self::DAYS);
        $month = fn () => $mine->answers()->where('created_at', '>=', $since);
        $chat = 'count(distinct coalesce(chat, id::text))';
        $sum = $month()->selectRaw("{$chat} as chats, count(*) as questions, count(*) filter (where state in ('found', 'answered')) as good, count(*) filter (where visit) as visits")->first();
        $days = $month()->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw("created_at::date as day, {$chat} as total")->groupBy('day')->pluck('total', 'day');
        $calls = $mine->brought()->where('created_at', '>=', now()->subYear())->where('status', 'booked')->get();
        $ends = $this->leads->ends(array_values(array_filter($calls->pluck('lead_id')->all())));
        $recent = $calls->filter(fn (Call $one): bool => $one->created_at->gte($since));
        $agent = $this->people->agents([$user->id])[$user->id] ?? null;
        $hours = $this->booker->hours($user->id);

        return Inertia::render('assistant/mine', [
            'numbers' => ['chats' => (int) ($sum->chats ?? 0), 'questions' => (int) ($sum->questions ?? 0), 'good' => (int) ($sum->good ?? 0), 'visits' => (int) ($sum->visits ?? 0), 'calls' => $recent->count(), 'won' => count(array_keys($ends, 'won', true))],
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'coming' => $mine->calls()->where('status', 'booked')->where('ends_at', '>', now())->whereNull('cleared_at')->orderBy('starts_at')->limit(30)->get()->map(fn (Call $one): array => ['id' => $one->id, 'name' => $one->name, 'phone' => $one->phone, 'about' => $one->about, 'start' => $one->starts_at->toIso8601String(), 'zone' => $one->zone, 'lead' => $one->lead_id, 'with' => $one->agent_id === $user->id ? null : $one->caller, 'video' => $one->room()]),
            // Someone who only shared the link learns that a call was booked, and never by whom.
            'others' => $recent->filter(fn (Call $one): bool => $one->link_user_id === $user->id && $one->agent_id !== $user->id && ($mine->agency === null || $one->agency_id !== $mine->agency))->map(fn (Call $one): array => ['id' => $one->id, 'with' => $one->caller, 'about' => $one->about, 'at' => $one->created_at->toIso8601String()])->values(),
            'places' => $this->places($mine, $month(), $recent, $ends), 'gaps' => $this->gaps($mine), 'replies' => $this->replies($mine),
            'hours' => $agent === null ? null : ['on' => $hours->is_on, 'days' => (object) $hours->days, 'state' => $hours->state], 'states' => CallHours::STATES,
            'link' => $agent === null ? ['path' => '/', 'title' => 'Social Real Estate'] : ['path' => "/agent/{$agent['slug']}", 'title' => "Ask {$agent['name']}"], 'all' => $mine->agency !== null,
        ]);
    }

    public function hours(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless(isset($this->people->agents([$user->id])[$user->id]), 403);
        $input = $request->validate(['on' => ['required', 'boolean'], 'state' => ['required', Rule::in(CallHours::STATES)], 'days' => ['present', 'array'], 'days.*' => ['array', 'size:2'], 'days.*.0' => ['required', 'date_format:H:i'], 'days.*.1' => ['required', 'date_format:H:i', 'after:days.*.0']], ['days.*.1.after' => 'The end must be later than the start.']);
        $days = array_intersect_key($input['days'], array_flip(range(1, 7)));
        ksort($days);
        $input['on'] && $days === [] && throw ValidationException::withMessages(['days' => 'Choose at least one day, or switch calls off.']);
        CallHours::query()->updateOrCreate(['user_id' => $user->id], ['is_on' => $input['on'], 'state' => $input['state'], 'days' => $days]);

        return back()->with('message', 'Saved.');
    }

    /** They answer once. Everyone who asks the same later gets it at once. */
    public function answer(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['gap' => ['required', 'integer'], 'answer' => ['required', 'string', 'min:2', 'max:600']], ['answer.required' => 'Write your answer.']);
        $mine = Mine::of($user, $this->current->get());
        $gap = DB::table('ai_answers')->whereIn('agent_id', $mine->agents)->where(['id' => $input['gap'], 'is_gap' => true])->first() ?? abort(404);
        $home = $gap->source === 'home' ? $gap->home_id : null;
        // An answer about an agent's own page is that agent's.
        DB::table('assistant_replies')->insert(['user_id' => $home === null ? $gap->agent_id : $user->id, 'home_id' => $home, 'question' => $gap->question, 'answer' => trim($input['answer']), 'created_at' => now(), 'updated_at' => now()]);
        $this->close($mine, $gap);

        return back()->with('message', 'Saved. The next person gets it at once.');
    }

    public function skip(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $mine = Mine::of($user, $this->current->get());
        $this->close($mine, DB::table('ai_answers')->whereIn('agent_id', $mine->agents)->where(['id' => $id, 'is_gap' => true])->first() ?? abort(404));

        return back()->with('message', 'Taken off the list.');
    }

    public function change(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['answer' => ['required', 'string', 'min:2', 'max:600']], ['answer.required' => 'Write your answer.']);
        $this->reply($user, $id)->update(['answer' => trim($input['answer']), 'updated_at' => now()]);

        return back()->with('message', 'Saved.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->reply($user, $id)->delete();

        return back()->with('message', 'Removed.');
    }

    public function cancel(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.required' => 'Tell them why.']);
        $call = Mine::of($user, $this->current->get())->calls()->whereKey($id)->firstOrFail();
        abort_unless($call->status === 'booked' && $call->starts_at->isFuture(), 409);
        $this->booker->cancel($call, false, $input['reason']);

        return back()->with('message', $call->email === null ? 'Cancelled. They gave no email, so please tell them yourself.' : 'Cancelled. We told them.');
    }

    private function close(Mine $mine, stdClass $gap): void
    {
        DB::table('ai_answers')->whereIn('agent_id', $mine->agents)->where(['is_gap' => true, 'home_id' => $gap->home_id])->whereRaw('lower(question) = ?', [Str::lower($gap->question)])->update(['is_gap' => false]);
    }

    private function reply(User $user, int $id): Builder
    {
        $query = DB::table('assistant_replies')->whereIn('user_id', Mine::of($user, $this->current->get())->agents)->where('id', $id);
        $query->exists() || abort(404);

        return $query;
    }

    /** @return list<array<string, mixed>> the same question many times is one line, the most common first */
    private function gaps(Mine $mine): array
    {
        $rows = DB::table('ai_answers')->whereIn('agent_id', $mine->agents)->where('is_gap', true)->selectRaw('max(id) as id, min(question) as question, source, home_id, count(*) as times, max(created_at) as at')->groupByRaw('lower(question), source, home_id')->orderByDesc('times')->orderByDesc('id')->limit(30)->get();

        return array_values($rows->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'question' => $one->question, 'where' => $one->source === 'home' ? $this->home((int) $one->home_id) : 'Your page', 'times' => (int) $one->times])->all());
    }

    /** @return list<array<string, mixed>> */
    private function replies(Mine $mine): array
    {
        return array_values(DB::table('assistant_replies')->whereIn('user_id', $mine->agents)->orderByDesc('id')->limit(100)->get()->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'question' => $one->question, 'answer' => $one->answer, 'where' => $one->home_id === null ? 'Your page' : $this->home((int) $one->home_id)])->all());
    }

    /**
     * @param  Collection<int, Call>  $calls
     * @param  array<int, string>  $ends
     * @return list<array{title: string, kind: string, chats: int, calls: int, won: int}> links, homes and their own page, the busiest first
     */
    private function places(Mine $mine, Builder $answers, Collection $calls, array $ends): array
    {
        $key = fn (string $source, ?int $home, ?int $link, bool $isOwn): string => $source === 'home' ? "home:{$home}" : ($source === 'agent' ? ($isOwn ? 'page:1' : 'page:0') : "link:{$link}");
        $rows = [];

        foreach ($answers->selectRaw("source, coalesce(agent_id = any(?::bigint[]), false) as own, case when source = 'home' then home_id end as home, case when source in ('link', 'site') then link_id end as link, count(distinct coalesce(chat, id::text)) as chats", ['{'.implode(',', $mine->agents).'}'])->groupByRaw("source, own, case when source = 'home' then home_id end, case when source in ('link', 'site') then link_id end")->orderByDesc('chats')->limit(40)->get() as $one) {
            $at = $key((string) $one->source, $one->home === null ? null : (int) $one->home, $one->link === null ? null : (int) $one->link, (bool) $one->own);
            $rows[$at] = ['chats' => (int) $one->chats + ($rows[$at]['chats'] ?? 0), 'calls' => 0, 'won' => 0];
        }

        foreach ($calls as $one) {
            $at = $key($one->source, $one->home_id, $one->link_id, in_array($one->agent_id, $mine->agents, true));
            $rows[$at] ??= ['chats' => 0, 'calls' => 0, 'won' => 0];
            $rows[$at]['calls']++;
            $one->lead_id !== null && ($ends[$one->lead_id] ?? '') === 'won' && $rows[$at]['won']++;
        }

        $links = $this->trail->named(array_values(array_map(intval(...), array_filter(array_map(fn (string $at): string => str_starts_with($at, 'link:') ? substr($at, 5) : '', array_keys($rows))))));
        $found = [];

        foreach ($rows as $at => $row) {
            [$kind, $id] = explode(':', $at);
            $found[] = ['title' => match ($kind) {
                'home' => $this->home((int) $id), 'page' => $id === '0' ? 'The page of an agent' : ($mine->agency === null ? 'Your page' : 'Pages of your agents'), default => $links[(int) $id]['title'] ?? 'Someone you introduced'
            }, 'kind' => $kind, ...$row];
        }

        usort($found, fn (array $a, array $b): int => [$b['won'], $b['calls'], $b['chats']] <=> [$a['won'], $a['calls'], $a['chats']]);

        return array_slice($found, 0, 20);
    }

    private function home(int $id): string
    {
        return (string) ($this->homes->find($id)->card['address'] ?? 'A home that is no longer here');
    }
}
