<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Help with words, and the numbers of an owner. */
final class HelpController
{
    public function __construct(private readonly Desk $desk) {}

    public function words(Request $request, StayWords $reader, Features $features): RedirectResponse
    {
        abort_unless($features->enabled('search.plain-words', $request->user()), 404);
        $typed = $request->validate(['words' => ['required', 'string', 'max:300']])['words'];
        $read = $reader->read($typed, $features->enabled('search.ai', $request->user()));

        $query = $read['query'];
        $boxes = $request->validate(['place' => ['nullable', 'string', 'max:120'], 'arrive' => ['nullable', 'date_format:Y-m-d'], 'leave' => ['nullable', 'date_format:Y-m-d', 'after:arrive'], 'guests' => ['nullable', 'integer', 'between:1,30']]);

        // What was chosen in the boxes counts, when the words do not say it.
        if (! isset($query['arrive']) && isset($boxes['arrive'], $boxes['leave'])) {
            $query = [...$query, 'arrive' => $boxes['arrive'], 'leave' => $boxes['leave']];
        }

        $query += array_filter(['place' => $boxes['place'] ?? null, 'guests' => $boxes['guests'] ?? null]);

        return redirect('/stays?'.http_build_query($query))->with('stayWords', ['typed' => $typed, 'left' => $read['left']]);
    }

    public function draft(#[CurrentUser] User $user, Request $request, Drafter $drafter, int $id): JsonResponse
    {
        return new JsonResponse($drafter->draft($this->now($user, $request, $id), $user, $request->boolean('photos')));
    }

    public function improve(#[CurrentUser] User $user, Request $request, Drafter $drafter, int $id): JsonResponse
    {
        $input = $request->validate(['how' => ['required', Rule::in(array_keys(Drafter::WAYS))], 'title' => ['nullable', 'string', 'max:60'], 'about' => ['required', 'string', 'max:5000']]);

        return new JsonResponse($drafter->improve($this->now($user, $request, $id), $user, $input['how'], (string) ($input['title'] ?? ''), $input['about']));
    }

    /** The stay with the facts as they stand in the form now. Nothing of it is saved. */
    private function now(User $user, Request $request, int $id): Stay
    {
        $stay = $this->desk->mine($user, $id)->load('photos');
        $number = ['nullable', 'integer', 'min:0', 'max:50'];

        return $stay->fill($request->validate(['kind' => ['sometimes', Rule::in(Lists::KINDS)], 'is_room' => ['sometimes', 'boolean'], 'suburb' => ['sometimes', 'string', 'max:80'], 'state' => ['sometimes', 'nullable', 'string', 'max:3'], 'guests' => ['sometimes', ...$number], 'bedrooms' => ['sometimes', ...$number], 'beds' => ['sometimes', ...$number], 'baths' => ['sometimes', ...$number]]));
    }

    public function numbers(#[CurrentUser] User $user, Request $request, Numbers $numbers, Reviews $reviews): Response
    {
        $stays = Stay::query()->with('photos')->where('user_id', $user->id)->whereNotNull('live_at')->orderBy('title')->get();
        $one = $stays->firstWhere('id', $request->integer('stay'));
        $some = $one === null ? $stays : $stays->only([$one->id]);
        $ids = array_values($some->modelKeys());
        $today = Nights::today();

        return Inertia::render('stays/numbers', [
            'stays' => $stays->map(fn (Stay $stay): array => ['id' => $stay->id, 'name' => $stay->name()])->values(), 'chosen' => $one?->id,
            'now' => $numbers->between($ids, $today->subDays(29), $today), 'before' => $numbers->between($ids, $today->subDays(59), $today->subDays(30)), 'days' => $numbers->days($ids),
            'homes' => $some->map(fn (Stay $stay): array => ['id' => $stay->id, 'name' => $stay->name(), 'photo' => $stay->photos->first()?->url('s'), 'status' => $stay->status, ...$numbers->between([$stay->id], $today->subDays(29), $today), 'stars' => $reviews->stars([$stay->id])[$stay->id] ?? null, 'tips' => $stay->status === 'live' ? $numbers->tips($stay) : []])->values(),
        ]);
    }
}
