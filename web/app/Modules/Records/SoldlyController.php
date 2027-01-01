<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Feeds\Contracts\SoldlyDoor;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The door for Soldly: a seller there says yes once, and Soldly sends the card here. Every call is signed with the key that both sides know.
 * Nothing opens an account by itself. The seller follows the link, signs in or joins with the same email, and takes the card.
 */
final class SoldlyController
{
    public function add(Request $request, SoldlyDoor $door): JsonResponse
    {
        $sent = $door->read($request->getContent(), (string) $request->header('Soldly-Signature')) ?? abort(401);
        $words = fn (int $most): array => ['nullable', 'string', "max:{$most}"];
        $rooms = array_combine(array_map(fn (string $key): string => "rooms.*.{$key}", array_keys(RoomsController::rules())), array_values(RoomsController::rules()));
        unset($rooms['rooms.*.extras.*'], $rooms['rooms.*.extras.*.name'], $rooms['rooms.*.extras.*.value'], $rooms['rooms.*.extras']);
        $input = Validator::make($sent, [
            'id' => ['required', 'string', 'max:80'], 'email' => ['required', 'email', 'max:190'], 'agreed_at' => ['required', 'date', 'before:+5 minutes'],
            'home' => ['required', 'array'], 'home.unit' => $words(20), 'home.street_number' => ['required', 'string', 'max:30'], 'home.street' => ['required', 'string', 'max:120'], 'home.suburb' => ['required', 'string', 'max:80'], 'home.state' => ['required', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'home.postcode' => ['required', 'digits:4'],
            'home.category' => ['required', Rule::in(Kind::Residential->categories())], ...array_fill_keys(['home.beds', 'home.baths', 'home.cars'], ['nullable', 'integer', 'between:0,99']), 'home.land_m2' => ['nullable', 'integer', 'between:1,100000000'], 'home.house_m2' => ['nullable', 'integer', 'between:1,1000000'],
            'rooms' => ['present', 'array', 'max:60'], ...$rooms, 'rooms.*.kind' => ['required', 'string', 'max:30'],
            'things' => ['present', 'array', 'max:300'], 'things.*.room' => ['nullable', 'integer', 'min:0'], 'things.*.name' => ['required', 'string', 'max:60'], 'things.*.brand' => $words(60), 'things.*.model' => $words(60), 'things.*.power' => $words(20), 'things.*.serial' => $words(80), 'things.*.paid' => ['nullable', 'numeric', 'between:0,10000000'], 'things.*.bought_on' => ['nullable', 'date'], 'things.*.warranty_until' => ['nullable', 'date'], 'things.*.stays' => ['required', 'boolean'],
        ])->validate();
        $token = Str::random(40);
        // The same card again brings a new link, and the newest words count.
        Arrival::query()->where('remote_id', $input['id'])->get()->each->delete();
        $one = Arrival::query()->create(['remote_id' => $input['id'], 'email' => Str::lower($input['email']), 'token_hash' => hash('sha256', $token), 'payload' => Arr::only($input, ['home', 'rooms', 'things', 'agreed_at']), 'ends_at' => now()->addDays(Arrival::DAYS)]);

        return response()->json(['id' => $one->id, 'link' => url("/property-card/soldly/{$token}"), 'ends_at' => $one->ends_at->toIso8601String()], 201);
    }

    /** One photo: {"room": 0, "photo": "base64"}. The room is its place in the list that came first. */
    public function photo(Request $request, SoldlyDoor $door, PictureMaker $pictures, int $arrival): JsonResponse
    {
        $sent = $door->read($request->getContent(), (string) $request->header('Soldly-Signature')) ?? abort(401);
        $one = Arrival::query()->where('ends_at', '>', now())->find($arrival) ?? abort(404);
        $room = is_int($sent['room'] ?? null) && $sent['room'] < count($one->payload['rooms']) ? $sent['room'] : null;
        $bytes = is_string($sent['photo'] ?? null) && strlen($sent['photo']) < 15_000_000 ? base64_decode($sent['photo'], true) : false;
        abort_if($bytes === false || count($one->photos) >= Arrival::MOST_PHOTOS, 422);

        try {
            $clean = $pictures->clean($bytes, 2000);
        } catch (BadPicture) {
            abort(422, 'We cannot read this photo.');
        }

        Storage::disk('local')->put($path = $one->folder().'/'.Str::random(40), Crypt::encryptString($clean));
        DB::transaction(function () use ($one, $room, $path): void {
            $now = Arrival::query()->lockForUpdate()->findOrFail($one->id);
            $now->update(['photos' => [...$now->photos, ['room' => $room, 'path' => $path]]]);
        });

        return response()->json(['ok' => true]);
    }

    public function show(#[CurrentUser] User $user, string $token): Response
    {
        $one = $this->find($token);
        $isMine = $this->isFor($user, $one);

        return Inertia::render('records/take', ['token' => $token, 'isMine' => $isMine, 'me' => $user->email, 'from' => 'Soldly', 'isAgent' => false, 'rooms' => count($one->payload['rooms']), 'photos' => count($one->photos), 'address' => $isMine ? implode(' ', array_filter([$one->payload['home']['street_number'], $one->payload['home']['street'], $one->payload['home']['suburb']])) : null]);
    }

    public function take(#[CurrentUser] User $user, Request $request, OwnerCards $cards, Store $store, string $token): RedirectResponse
    {
        $input = $request->validate(['yes' => ['required', 'boolean']]);
        $one = $this->find($token);
        abort_unless($this->isFor($user, $one), 403, 'This card is for another email.');

        if (! $input['yes']) {
            $one->delete();

            return redirect('/dashboard')->with('message', 'Thank you. The card is deleted here. Soldly still has its own.');
        }

        $card = DB::transaction(function () use ($user, $cards, $store, $one): int {
            ['home' => $home, 'rooms' => $rooms, 'things' => $things] = $one->payload;
            $card = $cards->add($user, [...$home, 'kind' => 'residential']);
            $record = Record::query()->create(['card_id' => $card, 'user_id' => $user->id, 'plan' => 'sell', 'house_m2' => $home['house_m2'] ?? null]);
            $ids = [];

            foreach (array_values($rooms) as $at => $room) {
                $ids[] = $record->rooms()->create([...$room, 'position' => $at])->id;
            }

            foreach ($things as $thing) {
                $record->things()->create([...Arr::except($thing, ['room']), 'paid' => isset($thing['paid']) ? (string) $thing['paid'] : null, 'room_id' => isset($thing['room']) ? ($ids[$thing['room']] ?? null) : null]);
            }

            foreach ($one->photos as $photo) {
                $store->keepBytes($record, $photo['room'] === null ? null : ($ids[$photo['room']] ?? null), Crypt::decryptString((string) Storage::disk('local')->get($photo['path'])));
            }

            $one->delete();

            return $card;
        });

        return redirect("/property-card/{$card}")->with('message', 'Your card from Soldly is here. Only you see it.');
    }

    private function find(string $token): Arrival
    {
        return Arrival::query()->where('token_hash', hash('sha256', $token))->where('ends_at', '>', now())->first() ?? abort(410, 'This link has ended, or was used already. Send the card from Soldly again.');
    }

    private function isFor(User $user, Arrival $one): bool
    {
        return $user->email_verified_at !== null && Str::lower($user->email) === $one->email;
    }
}
