<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Helpers of an owner. With the link they add photos, sizes, surfaces and appliances to the rooms that they were given.
 * They see what they added themselves, and never a photo, price, serial number, note or room of the owner.
 */
final class HelpersController
{
    /** What a helper may fill in. */
    private const FACTS = ['long_m', 'wide_m', 'ceiling_m', 'floor', 'walls', 'bench'];

    private const MOST_PHOTOS = 150;

    public function __construct(private readonly Desk $desk, private readonly Notifier $notifier) {}

    public function add(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'kind' => ['required', Rule::in(Helper::KINDS)], 'days' => ['required', Rule::in(Helper::DAYS)],
            'rooms' => ['required', 'array', 'min:1', 'max:60'], 'rooms.*' => ['integer', 'distinct', Rule::in($record->rooms->pluck('id')->all())], 'whole' => ['sometimes', 'boolean'], 'sorts' => ['sometimes', 'boolean'],
        ], ['name.required' => 'Who is it?', 'rooms.required' => 'Choose one room or more.']);
        abort_if($record->helpers()->where('ends_at', '>', now())->count() >= 10, 422, 'You have 10 helpers now. End one of them first.');
        Helper::invite($record, $input['name'], $input['kind'], array_values(array_map(intval(...), $input['rooms'])), (int) $input['days'], (bool) ($input['whole'] ?? false), (bool) ($input['sorts'] ?? false));

        return back()->with('message', 'The link is ready. Send it to '.$input['name'].'.');
    }

    /** What they added stays. */
    public function end(#[CurrentUser] User $user, int $card, int $helper): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        ($record->helpers()->find($helper) ?? abort(404))->update(['ends_at' => now()]);

        return back()->with('message', 'The link does not work any more. What they added stays.');
    }

    public function show(Request $request, OwnerCards $cards, Sorter $sorter, string $token): Response
    {
        $helper = Helper::by($token);

        if ($helper === null) {
            return Inertia::render('records/helper', ['home' => null])->toResponse($request)->setStatusCode(410);
        }

        $record = $helper->record;
        $owner = User::query()->findOrFail($record->user_id);
        $helper->seen_at ?? $helper->update(['seen_at' => now()]);
        $photos = $record->photos()->where('helper_id', $helper->id)->get();
        $things = $record->things()->where('helper_id', $helper->id)->get();
        $page = Inertia::render('records/helper', [
            'token' => $token, 'home' => ($cards->find($owner, $record->card_id) ?? abort(410))['address'], 'owner' => $owner->firstName(), 'name' => $helper->name, 'endsAt' => $helper->ends_at->toIso8601String(), 'choices' => Arr::only(Lists::CHOICES, ['floor', 'walls', 'bench', 'power', 'thing']),
            'whole' => $helper->whole, 'canSort' => $helper->whole && $helper->sorts && $sorter->isOn(), 'kinds' => $helper->whole ? Lists::GROUPS : [], 'loose' => $photos->where('kind', 'loose')->pluck('key')->values(), 'front' => $helper->whole ? $photos->where('kind', 'photo')->whereNull('room_id')->pluck('key')->values() : [],
            'rooms' => $record->rooms()->whereKey($helper->open())->get()->map(fn (Room $one): array => [
                'id' => $one->id, 'title' => $one->title(), ...$one->only(self::FACTS), 'hasBench' => in_array($one->kind, Lists::WET, true),
                'photos' => $photos->where('room_id', $one->id)->pluck('key')->values(), 'things' => $things->where('room_id', $one->id)->map(fn (Thing $thing): array => $thing->only(['id', 'name', 'brand', 'model']))->values(),
            ]),
        ])->toResponse($request);
        $page->headers->set('X-Robots-Tag', 'noindex');
        $page->headers->set('Referrer-Policy', 'no-referrer');

        return $page;
    }

    public function photo(string $token, string $key): HttpResponse
    {
        $helper = $this->helper($token);

        return RoomsController::send($helper->record->photos()->where(['helper_id' => $helper->id, 'key' => $key])->firstOrFail(), true);
    }

    public function addPhoto(Request $request, Store $store, string $token): JsonResponse
    {
        $helper = $this->helper($token);
        $input = $request->validate(Arr::only(RoomsController::photoRules(), ['key', 'photo']) + ['room' => [$helper->whole ? 'nullable' : 'required', Rule::in($helper->open())]], RoomsController::PHOTO_WORDS);
        $record = $helper->record;
        abort_if($record->photos()->where('helper_id', $helper->id)->count() >= self::MOST_PHOTOS, 422, 'You added '.self::MOST_PHOTOS.' photos. That is the most with one link.');
        $room = isset($input['room']) ? $record->rooms()->findOrFail((int) $input['room']) : null;
        $photo = $store->add($record, $room, $request->file('photo'), $input['key'], $room === null ? 'loose' : 'photo', $helper->name);

        if ($photo->wasRecentlyCreated) {
            $room === null || $photo->placeIn($room);
            $photo->update(['helper_id' => $helper->id, 'is_new' => true]);
        }

        $this->tell($helper);

        return response()->json(['photo' => ['key' => $photo->key]]);
    }

    /** Only with the yes of the owner, and only what this helper sent. */
    public function sort(Request $request, Sorter $sorter, string $token): JsonResponse
    {
        $helper = $this->helper($token);
        abort_unless($helper->whole && $helper->sorts, 403);
        $keys = $request->validate(PhotosController::KEYS)['keys'];

        return response()->json(['placed' => $sorter->sort($helper->record, $helper->record->photos()->where(['helper_id' => $helper->id, 'kind' => 'loose'])->whereIn('key', $keys)->get())]);
    }

    public function movePhoto(Request $request, string $token, string $key): RedirectResponse
    {
        $helper = $this->helper($token);
        abort_unless($helper->whole, 403);
        $photo = $helper->record->photos()->where(['helper_id' => $helper->id, 'key' => $key])->firstOrFail();
        PhotosController::put($helper->record, $photo, $request->validate(PhotosController::placeRules($helper->record)));

        return back();
    }

    /** A photographer finds a room that the owner did not think of. */
    public function addRoom(Request $request, string $token): RedirectResponse
    {
        $helper = $this->helper($token);
        abort_unless($helper->whole, 403);
        $input = $request->validate(['kind' => ['required', 'string', 'max:30'], 'name' => ['nullable', 'string', 'max:40']], ['kind.required' => 'Choose a room.']);
        $room = $helper->record->addRoom(trim($input['kind']), $input['name'] ?? null) ?? abort(422, 'A home can have '.Record::MOST_ROOMS.' rooms here.');

        return back()->with('message', "{$room->title()} is there.");
    }

    public function dropPhoto(string $token, string $key): JsonResponse
    {
        $helper = $this->helper($token);
        $helper->record->photos()->where(['helper_id' => $helper->id, 'key' => $key])->firstOrFail()->delete();

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, string $token, int $room): RedirectResponse
    {
        $helper = $this->helper($token);
        abort_unless(in_array($room, $helper->open(), true), 404);
        $new = $request->validate(Arr::only(RoomsController::rules(), self::FACTS));
        $one = $helper->record->rooms()->findOrFail($room);
        // The first value counts, so the owner can go back to what they had.
        $before = ($one->changed['before'] ?? []) + array_filter($one->only(array_keys($new)), fn (mixed $was, string $key): bool => $was != $new[$key], ARRAY_FILTER_USE_BOTH);
        $one->update([...$new, 'changed' => $before === [] ? null : ['by' => $helper->name, 'before' => $before]]);
        $this->tell($helper);

        return back();
    }

    public function addThing(Request $request, string $token): RedirectResponse
    {
        $helper = $this->helper($token);
        $input = $request->validate(['room_id' => ['required', Rule::in($helper->open())], 'name' => ['required', 'string', 'max:60'], 'brand' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:60'], 'power' => ['nullable', Rule::in(Lists::CHOICES['power'])]], ['name.required' => 'What is it? Such as Oven.']);
        abort_if($helper->record->things()->count() >= 300, 422, 'This home has 300 things already.');
        $helper->record->things()->create([...$input, 'helper_id' => $helper->id, 'is_new' => true]);
        $this->tell($helper);

        return back()->with('message', 'Added.');
    }

    private function helper(string $token): Helper
    {
        return Helper::by($token) ?? abort(410, 'This link has ended. Ask the owner for a new one.');
    }

    /** The owner hears of it once a day at most. */
    private function tell(Helper $helper): void
    {
        $owner = User::query()->find($helper->record->user_id);
        $owner === null || $this->notifier->tell($owner, new Alert(AlertKind::Card, "card.help.{$helper->id}.".now()->toDateString(), "{$helper->name} added to your Property Card", 'Look at it, and keep it or remove it.', "/property-card/{$helper->record->card_id}", wait: 30));
    }
}
