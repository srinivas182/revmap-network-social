<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** All photos of a home on one page: send many at once, let AI find the rooms, and drag what is in the wrong place. */
final class PhotosController
{
    public function __construct(private readonly Desk $desk) {}

    public function index(#[CurrentUser] User $user, Sorter $sorter, int $card): Response
    {
        [$record, $home] = $this->desk->open($user, $card);

        return Inertia::render('records/photos', [
            'home' => ['id' => $card, 'address' => $home['address']], 'canSort' => $sorter->isOn(), 'kinds' => Lists::GROUPS, 'most' => Store::MOST,
            'rooms' => $record->rooms->map(fn (Room $one): array => ['id' => $one->id, 'title' => $one->title()])->values(),
            'photos' => $record->photos->whereIn('kind', ['photo', 'loose'])->map(fn (Photo $one): array => $one->view())->values(),
        ]);
    }

    /** A few at a time, so the page can say how far it is. */
    public function sort(#[CurrentUser] User $user, Request $request, Sorter $sorter, int $card): JsonResponse
    {
        [$record] = $this->desk->open($user, $card);
        $keys = $request->validate(self::KEYS)['keys'];

        return response()->json(['placed' => $sorter->sort($record, $record->photos->where('kind', 'loose')->whereIn('key', $keys))]);
    }

    public const KEYS = ['keys' => ['required', 'array', 'min:1', 'max:'.Sorter::MOST], 'keys.*' => ['uuid', 'distinct']];

    /** Another room, another place in the row, or a few words of their own. */
    public function move(#[CurrentUser] User $user, Request $request, int $card, int $photo): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $one = $record->photos->whereIn('kind', ['photo', 'loose'])->firstWhere('id', $photo) ?? abort(404);
        $input = $request->validate([...self::placeRules($record), 'name' => ['sometimes', 'nullable', 'string', 'max:60'], 'order' => ['sometimes', 'array', 'max:'.Store::MOST], 'order.*' => ['integer', 'distinct']]);
        array_key_exists('name', $input) && $one->update(['name' => $input['name']]);
        self::put($record, $one, $input);
        isset($input['order']) && $record->orderPhotos(array_values(array_map(intval(...), $input['order'])));

        return back();
    }

    /** The rooms in the order of the owner, for the page, the PDF and the listing. */
    public function orderRooms(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $order = $request->validate(['rooms' => ['required', 'array', 'max:100'], 'rooms.*' => ['integer', 'distinct', Rule::in($record->rooms->pluck('id')->all())]])['rooms'];

        foreach (array_values($order) as $at => $id) {
            $record->rooms->find((int) $id)?->update(['position' => $at + 1]);
        }

        return back();
    }

    /** @return array<string, list<mixed>> */
    public static function placeRules(Record $record): array
    {
        return ['to' => ['sometimes', Rule::in(['front', 'loose', 'new', ...$record->rooms->map(fn (Room $one): string => (string) $one->id)->all()])], 'kind' => ['required_if:to,new', 'nullable', 'string', 'max:30']];
    }

    /** @param array<string, mixed> $input */
    public static function put(Record $record, Photo $photo, array $input): ?Room
    {
        $to = (string) ($input['to'] ?? '');

        if ($to === '') {
            return null;
        }

        if ($to === 'loose') {
            $photo->update(['kind' => 'loose', 'room_id' => null, 'by_ai' => false, 'position' => 0]);

            return null;
        }

        $room = match ($to) {
            'front' => null,
            'new' => $record->addRoom(trim((string) $input['kind'])) ?? abort(422, 'A home can have '.Record::MOST_ROOMS.' rooms here.'),
            default => $record->rooms->find((int) $to) ?? abort(404),
        };
        // In the same place already: what AI chose is right, so the mark goes.
        $photo->kind === 'photo' && $photo->room_id === $room?->id ? $photo->update(['by_ai' => false]) : $photo->placeIn($room);

        return $room;
    }
}
