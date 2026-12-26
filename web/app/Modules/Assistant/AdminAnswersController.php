<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Contracts\Writer;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** What people ask, what we could not answer, and what the assistant may do. */
final class AdminAnswersController
{
    public const PARTS = ['homes' => 'Find homes', 'home' => 'Answer about a home', 'prices' => 'Explain fees', 'help' => 'Answer from help pages', 'work' => 'Their own jobs and numbers'];

    public const GROUPS = ['visitors' => 'Visitors', 'members' => 'Members', 'workers' => 'Agents and businesses'];

    public function index(Request $request, Credits $credits, Voice $voice, Settings $settings, Features $features, Writer $writer): Response
    {
        $month = fn () => DB::table('ai_answers')->where('created_at', '>=', now()->subDays(30));
        $sum = $month()->selectRaw("count(*) as total, count(*) filter (where state in ('found', 'answered')) as good, count(*) filter (where helped) as helped, count(helped) as voted, count(*) filter (where handed) as handed, count(*) filter (where is_general) as general")->first();
        $days = $month()->where('created_at', '>=', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $votes = DB::table('ai_votes')->where('day', '>=', now()->subDays(30)->toDateString())->selectRaw('count(*) as total, count(*) filter (where good) as good')->first();
        $show = in_array($request->query('show'), ['unknown', 'bad', 'refused', 'general'], true) ? $request->query('show') : 'unknown';
        $rows = $month()->when($show === 'bad', fn ($query) => $query->where('helped', false))->when($show === 'general', fn ($query) => $query->where('is_general', true))->when(in_array($show, ['unknown', 'refused'], true), fn ($query) => $query->where('state', $show))
            // The same question many times is one line, and the most common one needs a help page first.
            ->selectRaw('max(id) as id, min(question) as question, (array_agg(answer order by id desc))[1] as answer, (array_agg(sources order by id desc))[1] as sources, (array_agg(who order by id desc))[1] as who, bool_or(by_ai) as by_ai, count(*) filter (where handed) as handed, count(*) as times, max(created_at) as created_at')
            ->groupByRaw("lower(regexp_replace(question, '[^[:alnum:] ]+', '', 'g'))")->orderByDesc('times')->orderByDesc('id')->limit(60)->get();

        return Inertia::render('assistant/answers', [
            'ready' => $writer->isReady(), 'audience' => $features->audience('assistant.ask')->label(), 'total' => (int) ($sum->total ?? 0), 'good' => (int) ($sum->good ?? 0), 'helped' => (int) ($sum->helped ?? 0), 'voted' => (int) ($sum->voted ?? 0), 'handed' => (int) ($sum->handed ?? 0),
            'general' => (int) ($sum->general ?? 0), 'calls' => Call::query()->where('created_at', '>=', now()->subDays(30))->where('status', 'booked')->count(), 'callsSre' => Call::query()->where('created_at', '>=', now()->subDays(30))->where(['status' => 'booked', 'kind' => 'sre'])->count(),
            'voice' => $voice->month(), 'voiceLimit' => (int) $settings->get('assistant.voice-limit'),
            'spent' => round($credits->spentCents() / 100, 2), 'limit' => (int) $settings->get('assistant.month-limit'), 'savesTime' => ['good' => (int) ($votes->good ?? 0), 'total' => (int) ($votes->total ?? 0)],
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'show' => $show, 'rows' => $rows->map(fn (stdClass $one): array => ['id' => $one->id, 'question' => $one->question, 'answer' => $one->answer, 'who' => self::GROUPS[$one->who] ?? $one->who, 'handed' => (int) $one->handed, 'times' => (int) $one->times, 'ai' => (bool) $one->by_ai, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'sources' => json_decode($one->sources, true)]),
            'parts' => self::PARTS, 'groups' => self::GROUPS, 'may' => array_map(fn (string $group): array => array_values(array_filter(explode(',', (string) $settings->real("assistant.may-{$group}")))), array_combine(array_keys(self::GROUPS), array_keys(self::GROUPS))), 'help' => $features->enabled('support.on', $request->user()),
        ]);
    }

    public function change(Request $request, Settings $settings): RedirectResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300'], 'may' => ['required', 'array:'.implode(',', array_keys(self::GROUPS))], 'may.*' => ['array'], 'may.*.*' => [Rule::in(array_keys(self::PARTS))]]);

        foreach (array_keys(self::GROUPS) as $group) {
            $settings->set("assistant.may-{$group}", implode(',', array_values(array_intersect(array_keys(self::PARTS), $input['may'][$group] ?? []))), $input['reason']);
        }

        return back()->with('message', 'Saved.');
    }
}
