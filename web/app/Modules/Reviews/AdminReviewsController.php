<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HQ looks at complaints and at words that need a person. */
final class AdminReviewsController
{
    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), ['live', 'off'], true) ? (string) $request->query('show') : 'todo';
        $open = $request->integer('open');
        $todo = fn ($some) => $some->where('status', 'waiting')->orWhere('reply_waits', true)->orWhereHas('complaints', fn ($one) => $one->where('status', 'open'));
        $rows = Review::query()->with(['agent', 'complaints' => fn ($some) => $some->latest('id')])
            ->when($open > 0, fn ($some) => $some->whereKey($open), fn ($some) => $show === 'todo' ? $some->where($todo) : $some->where('status', $show))
            ->orderBy('id', $show === 'todo' ? 'asc' : 'desc')->simplePaginate(15)->withQueryString();
        $live = Review::query()->live();
        $spread = (clone $live)->toBase()->selectRaw('stars, count(*) as total')->groupBy('stars')->pluck('total', 'stars');
        $weeks = Review::query()->toBase()->where('created_at', '>=', now()->subWeeks(11)->startOfWeek())->selectRaw("date_trunc('week', created_at)::date as week, count(*) as total")->groupBy('week')->pluck('total', 'week');
        $asked = Ask::query()->whereNotNull('sent_at')->count();

        return Inertia::render('reviews/admin', [
            'show' => $open > 0 ? 'one' : $show, 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl(),
            'reviews' => array_map(fn (Review $one): array => [...$one->card(), 'agent' => ['id' => $one->agent_id, 'name' => $one->agent->name], 'status' => $one->status, 'why' => $one->why, 'reply' => $one->reply, 'replyWaits' => $one->reply_waits, 'home' => $one->listing_id, 'complaints' => $one->complaints->map(fn (Complaint $two): array => ['id' => $two->id, 'reason' => Complaint::REASONS[$two->reason] ?? $two->reason, 'words' => $two->words, 'byAgent' => $two->by_agent, 'status' => $two->status, 'at' => $two->created_at->toIso8601String()])->all()], $rows->items()),
            'numbers' => ['todo' => Review::query()->where($todo)->count(), 'live' => (clone $live)->count(), 'average' => $spread->isEmpty() ? null : round((float) (clone $live)->avg('stars'), 1), 'answered' => (clone $live)->whereNotNull('reply')->count(), 'asked' => $asked, 'wrote' => Ask::query()->whereNotNull('sent_at')->whereHas('review')->count(), 'off' => Review::query()->where('status', 'off')->count(), 'agents' => (clone $live)->distinct()->count('agent_id')],
            'spread' => array_map(fn (int $stars): array => ['stars' => $stars, 'total' => (int) ($spread[$stars] ?? 0)], [5, 4, 3, 2, 1]),
            'weeks' => array_map(fn (int $ago): array => ['at' => $week = now()->subWeeks($ago)->startOfWeek()->toDateString(), 'total' => (int) ($weeks[$week] ?? 0)], range(11, 0)),
        ]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Desk $desk, int $id): RedirectResponse
    {
        $input = $request->validate(['live' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => 'Type why.', 'reason.min' => 'Type a few words more.']);
        $review = Review::query()->with('agent')->findOrFail($id);
        abort_if(in_array($user->id, [$review->person_id, $review->agent_id], true), 403);
        $desk->decide($review, $user, (bool) $input['live'], $input['reason']);

        return redirect('/admin/reviews')->with('message', $input['live'] ? 'The review is on the site.' : 'The review is off the site. We told them why.');
    }
}
