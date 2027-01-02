<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** One room: its photos, size and surfaces, and what stands in it. */
final class RoomsController
{
    public function __construct(private readonly Desk $desk) {}

    public function add(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $input = $request->validate(['kind' => ['required', 'string', 'max:30'], 'name' => ['nullable', 'string', 'max:40']], ['kind.required' => 'Choose a room.']);
        abort_if($record->rooms->count() >= Record::MOST_ROOMS, 422, 'A home can have '.Record::MOST_ROOMS.' rooms here.');
        $room = $record->rooms()->create([...$input, 'position' => (int) $record->rooms->max('position') + 1]);

        return $request->boolean('stay') ? back() : redirect("/property-card/{$card}/rooms/{$room->id}");
    }

    public function show(#[CurrentUser] User $user, int $card, int $room): Response
    {
        [$record, $home] = $this->desk->open($user, $card);
        $one = $record->rooms->find($room) ?? abort(404);
        $order = $record->rooms->pluck('id')->values();
        $at = (int) $order->search($room);

        return Inertia::render('records/room', [
            'home' => ['id' => $card, 'address' => $home['address']], 'room' => ['id' => $one->id, 'title' => $one->title(), 'area' => $one->area(), 'done' => $one->done($record->photos), 'missing' => $one->missing($record->photos), 'changedBy' => $one->changed['by'] ?? null, 'before' => $one->changed['before'] ?? [], ...$one->only(Room::FACTS)],
            'photos' => $record->photos->where('room_id', $room)->map(fn (Photo $photo): array => $photo->view())->values(), 'things' => $record->things->where('room_id', $room)->map(fn (Thing $thing): array => $thing->view())->values(),
            'before' => $order->get($at - 1), 'next' => $order->get($at + 1), 'kinds' => Lists::ROOMS, 'choices' => Lists::CHOICES, 'hasBench' => in_array($one->kind, Lists::WET, true),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, int $card, int $room): RedirectResponse
    {
        $new = $request->validate(self::rules(), ['*.numeric' => 'Use a number, such as 4.2.', '*.between' => 'Please check this number.']);
        $one = $this->room($user, $card, $room);
        // What the owner types is theirs, so there is nothing left to decide about it.
        $before = array_diff_key($one->changed['before'] ?? [], $new);
        $one->update([...$new, 'changed' => $before === [] ? null : ['by' => $one->changed['by'] ?? '', 'before' => $before]]);

        return back();
    }

    public function copy(#[CurrentUser] User $user, int $card, int $room): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        abort_if($record->rooms->count() >= Record::MOST_ROOMS, 422, 'A home can have '.Record::MOST_ROOMS.' rooms here.');
        $one = $record->rooms->find($room) ?? abort(404);
        $new = $one->replicate();
        // The photos and machines are of the other room. The size and the surfaces are often the same.
        $new->fill(['name' => mb_substr($one->kind.' '.($record->rooms->where('kind', $one->kind)->count() + 1), 0, 40), 'notes' => null, 'changed' => null, 'position' => (int) $record->rooms->max('position') + 1])->save();

        return redirect("/property-card/{$card}/rooms/{$new->id}")->with('message', 'Copied, without the photos.');
    }

    public function remove(#[CurrentUser] User $user, int $card, int $room): RedirectResponse
    {
        $one = $this->room($user, $card, $room);
        Photo::query()->where('room_id', $one->id)->get()->each->delete();
        $one->delete();

        return redirect("/property-card/{$card}")->with('message', "{$one->title()} is removed, with its photos.");
    }

    public function addPhoto(#[CurrentUser] User $user, Request $request, Store $store, int $card): JsonResponse
    {
        [$record] = $this->desk->open($user, $card);
        $input = $request->validate(self::photoRules(), self::PHOTO_WORDS);
        $room = isset($input['room']) ? ($record->rooms->find((int) $input['room']) ?? abort(404)) : null;
        $photo = $store->add($record, $room, $request->file('photo'), $input['key'], $input['kind'] ?? 'photo');
        // The last one goes to the end of its room.
        $photo->wasRecentlyCreated && $photo->kind === 'photo' && $photo->placeIn($room);

        return response()->json(['photo' => $photo->view()]);
    }

    public function photo(#[CurrentUser] User $user, Request $request, string $key): HttpResponse
    {
        $photo = Photo::query()->where('key', $key)->firstOrFail();
        abort_unless(Record::query()->whereKey($photo->record_id)->where('user_id', $user->id)->exists(), 404);

        return self::send($photo, $request->boolean('small'));
    }

    public function dropPhoto(#[CurrentUser] User $user, string $key): JsonResponse
    {
        $photo = Photo::query()->where('key', $key)->firstOrFail();
        abort_unless(Record::query()->whereKey($photo->record_id)->where('user_id', $user->id)->exists(), 404);
        $photo->delete();

        return response()->json(['ok' => true]);
    }

    public function addThing(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        abort_if($record->things->count() >= 300, 422, 'You have 300 things here. Please remove some first.');
        $record->things()->create($this->thing($request, $record));

        return back()->with('message', 'Saved.');
    }

    public function changeThing(#[CurrentUser] User $user, Request $request, int $card, int $thing): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        ($record->things->find($thing) ?? abort(404))->update([...$this->thing($request, $record), 'is_new' => false]);

        return back()->with('message', 'Saved.');
    }

    public function dropThing(#[CurrentUser] User $user, int $card, int $thing): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $one = $record->things->find($thing) ?? abort(404);
        // The label and the receipt belong to nothing else.
        $record->photos->whereIn('id', array_filter([$one->label_id, $one->receipt_id]))->each(fn (Photo $photo) => $photo->delete());
        $one->delete();

        return back()->with('message', "{$one->name} is removed.");
    }

    /** Reads brand and model from the photo of a label. The page covers the serial number before it sends the photo. */
    public function label(#[CurrentUser] User $user, Request $request, Label $label, int $card): JsonResponse
    {
        $this->desk->open($user, $card);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192']], self::PHOTO_WORDS);

        return response()->json($label->read((string) $request->file('photo')->get()))->header('Cache-Control', 'no-store');
    }

    public const PHOTO_WORDS = ['photo.required' => 'Choose a photo.', 'photo.mimes' => 'Use a photo, or a PDF for a receipt.', 'photo.max' => 'Use a file under 20 MB.'];

    /** @return array<string, list<mixed>> */
    public static function photoRules(): array
    {
        return ['key' => ['required', 'uuid'], 'room' => ['nullable', 'integer'], 'kind' => ['nullable', Rule::in(['photo', 'loose', 'label', 'receipt'])], 'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480']];
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $words = fn (int $most): array => ['sometimes', 'nullable', 'string', "max:{$most}"];
        $metres = ['sometimes', 'nullable', 'numeric', 'between:0.1,200'];

        return [
            'kind' => ['sometimes', 'required', 'string', 'max:30'], 'name' => $words(40), 'long_m' => $metres, 'wide_m' => $metres, 'area_m2' => ['sometimes', 'nullable', 'numeric', 'between:0.1,20000'], 'ceiling_m' => ['sometimes', 'nullable', 'numeric', 'between:1,30'],
            'floor' => $words(60), 'walls' => $words(60), 'ceiling' => $words(60), 'bench' => $words(60), 'heating' => $words(60), 'window_type' => $words(60), 'window_cover' => $words(60), 'window_size' => $words(60), 'window_locks' => ['sometimes', 'nullable', 'boolean'], 'storage' => $words(200), 'notes' => $words(1000),
            'extras' => ['sometimes', 'array', 'max:20'], 'extras.*' => ['array:name,value'], 'extras.*.name' => ['required', 'string', 'max:40'], 'extras.*.value' => ['required', 'string', 'max:120'],
        ];
    }

    public static function send(Photo $photo, bool $isSmall = false): HttpResponse
    {
        $isPicture = str_starts_with($photo->mime, 'image/');

        return response($photo->bytes($isSmall), 200, ['Content-Type' => $photo->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $isPicture ? 'private, max-age=86400' : 'private, no-store', ...($isPicture ? [] : ['Content-Disposition' => HeaderUtils::makeDisposition('attachment', $photo->name ?? 'receipt.pdf', 'receipt.pdf')])]);
    }

    private function room(User $user, int $card, int $room): Room
    {
        [$record] = $this->desk->open($user, $card);

        return $record->rooms->find($room) ?? abort(404);
    }

    /** @return array<string, mixed> */
    private function thing(Request $request, Record $record): array
    {
        $mine = fn (string $kind): array => ['nullable', 'integer', Rule::in($record->photos->where('kind', $kind)->pluck('id')->all())];
        $month = ['nullable', 'date_format:Y-m'];
        $input = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'room_id' => ['nullable', 'integer', Rule::in($record->rooms->pluck('id')->all())], 'brand' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:60'], 'power' => ['nullable', 'string', 'max:20'], 'serial' => ['nullable', 'string', 'max:80'],
            'paid' => ['nullable', 'numeric', 'between:0,10000000'], 'bought_on' => [...$month, 'before_or_equal:today'], 'warranty_until' => $month, 'stays' => ['required', 'boolean'], 'notes' => ['nullable', 'string', 'max:300'],
            'photo_id' => $mine('photo'), 'spot_x' => ['nullable', 'integer', 'between:0,100'], 'spot_y' => ['nullable', 'integer', 'between:0,100'], 'label_id' => $mine('label'), 'receipt_id' => $mine('receipt'),
        ], ['name.required' => 'What is it? Such as Oven.', 'bought_on.*' => 'Choose a month that is not in the future.', 'paid.*' => 'Type the price in dollars.']);

        foreach (['bought_on', 'warranty_until'] as $day) {
            isset($input[$day]) && $input[$day] = CarbonImmutable::createFromFormat('!Y-m', $input[$day])?->toDateString();
        }

        return [...$input, 'paid' => isset($input['paid']) ? (string) $input['paid'] : null];
    }
}
