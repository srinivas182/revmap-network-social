<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Search\Contracts\SharedFolders;
use App\Modules\Tools\Contracts\BuyerTotals;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Looking at a home on a phone, and homes beside each other. */
final class ChecksController
{
    /** How ready a buyer is. Only they say it, and only with their yes. */
    private const WHEN = ['now' => 'as soon as possible', 'soon' => 'in the next three months', 'later' => 'later, still looking'];

    private const LOAN = ['yes' => 'approved', 'soon' => 'asked for', 'no' => 'not yet', 'none' => 'not needed'];

    public function __construct(private readonly Places $places, private readonly SharedFolders $folders) {}

    public function show(#[CurrentUser] User $user, OpenTimes $times, string $at): Response
    {
        $place = $this->place($user, $at);
        $check = $this->mine($user, $place)->load('photos');
        $seen = $place->seen;

        return Inertia::render('tools/check', [
            'at' => $at, 'home' => $place->card, 'isHere' => $place->listingId !== null,
            'parts' => array_map(fn (array $part): array => ['title' => $part['title'], 'items' => array_map(fn (array $one): array => ['question' => $one[0], 'name' => $one[1], 'weight' => $one[2], 'best' => $one[3], 'worst' => $one[4], 'ask' => $one[5]], $part['items'])], Items::PARTS),
            'check' => [...$check->only(['stars', 'verdict', 'price', 'words', 'is_shown', 'counts', 'version']), 'items' => (object) $check->items, 'photos' => $check->photos->map(fn (CheckPhoto $one): array => ['key' => $one->key, 'item' => $one->item])->all(), 'sentAt' => $check->sent_at?->toIso8601String()],
            'agreement' => $place->listingId === null ? '' : $this->agreement($times->home($place->listingId)->host ?? 'the agent'), 'mayTell' => $place->mayTell, 'others' => $this->others($user, $place),
            'own' => $seen === null || $seen->card_id !== null ? null : [...$seen->only(['id', 'link', 'price', 'beds', 'baths', 'cars', 'land']), 'folder' => $seen->folder_id, 'mine' => $seen->user_id === $user->id, 'by' => $seen->user->firstName()],
            // Two people rate it together when they share a folder.
            'mayInvite' => $this->mayInvite($user, $place), 'enough' => BuyerTotals::ENOUGH,
            'folders' => $seen?->user_id === $user->id ? $this->folders->choices($user) : [],
        ]);
    }

    /** One press from the score to the person who rates it too. The home goes into a folder first, if it is in none (Wes, 2 January 2027). */
    public function invite(#[CurrentUser] User $user, string $at): RedirectResponse
    {
        $place = $this->place($user, $at);
        abort_unless($this->mayInvite($user, $place), 403);

        if ($place->seen !== null) {
            return redirect("/saved/folders/{$place->seen->folder_id}?tab=people");
        }

        $this->folders->keep($user, (int) $place->listingId);
        $folder = $this->folders->with($user, (int) $place->listingId);

        // In a folder of someone else already: that one is for both of them.
        return redirect($folder === null ? '/saved/folders' : "/saved/folders/{$folder}?tab=people");
    }

    private function mayInvite(User $user, Place $place): bool
    {
        return $place->seen === null ? $place->listingId !== null : $place->seen->user_id === $user->id && $place->seen->folder_id !== null;
    }

    /** Saves everything at once. A save that waited on the phone never takes the place of a newer one. */
    public function save(#[CurrentUser] User $user, Request $request, string $at): JsonResponse
    {
        $place = $this->place($user, $at);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'items' => ['present', 'array', 'max:60'], 'items.*' => ['array'], 'items.*.mark' => ['nullable', Rule::in([1, 2, 3, 4, 5, ...array_keys(Items::SKIPS), ...array_keys(Items::BEFORE)])], 'items.*.note' => ['nullable', 'string', 'max:300'], 'items.*.name' => ['nullable', 'string', 'max:40'],
            'stars' => ['nullable', 'integer', 'between:1,5'], 'verdict' => ['nullable', Rule::in(['yes', 'maybe', 'no'])], 'price' => ['nullable', Rule::in(['low', 'right', 'high'])], 'words' => ['nullable', 'string', 'max:2000'], 'is_shown' => ['required', 'boolean'], 'counts' => ['sometimes', 'boolean'],
        ]);
        $check = $this->mine($user, $place);

        if ($check->exists && $check->version > $input['version']) {
            return response()->json(['ok' => true, 'version' => $check->version]);
        }

        $check->fill([...$input, 'items' => $this->items($input['items'])])->save();
        $place->listingId === null || $this->folders->keep($user, $place->listingId);

        return response()->json(['ok' => true, 'version' => $check->version]);
    }

    /** What the buyer said, sorted into marks. Nothing is kept here: the page shows it, and they say yes. */
    public function hear(#[CurrentUser] User $user, Request $request, Talk $talk, string $at): JsonResponse
    {
        $this->place($user, $at);

        return response()->json(['marks' => $talk->sort($request->validate(['words' => ['required', 'string', 'max:800']])['words'])])->header('Cache-Control', 'no-store');
    }

    public function addPhoto(#[CurrentUser] User $user, Request $request, PictureMaker $pictures, string $at): JsonResponse
    {
        $place = $this->place($user, $at);
        $input = $request->validate(['key' => ['required', 'uuid'], 'item' => ['nullable', 'string', fn (string $name, mixed $value, callable $fail) => isset(Items::all()[$value]) || $value === 'front' || Items::isOwnRoom((string) $value) ? null : $fail('Choose what it shows.')], 'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480']], ['photo.mimes' => 'Use a photo.', 'photo.max' => 'Use a photo under 20 MB.']);
        $check = $this->mine($user, $place);
        $check->exists || $check->save();

        if ($check->photos()->where('key', $input['key'])->exists()) {
            return response()->json(['ok' => true]);
        }

        abort_if($check->photos()->count() >= 40, 422, 'You have 40 photos of this home.');

        try {
            $bytes = $pictures->clean((string) $request->file('photo')->get(), 1600);
        } catch (BadPicture) {
            throw ValidationException::withMessages(['photo' => 'We cannot read this photo.']);
        }

        Storage::disk('local')->put($path = "home-checks/{$user->id}/".Str::random(40), Crypt::encryptString($bytes));
        $check->photos()->create(['key' => $input['key'], 'item' => $input['item'] ?? null, 'path' => $path]);

        return response()->json(['ok' => true]);
    }

    public function photo(#[CurrentUser] User $user, string $key): HttpResponse
    {
        $photo = CheckPhoto::query()->where('key', $key)->firstOrFail();
        $check = HomeCheck::query()->findOrFail($photo->check_id);

        if ($check->user_id !== $user->id) {
            $place = $check->is_shown ? $this->places->find($user, $check->at()) : null;
            abort_unless($place !== null && in_array($check->user_id, $this->places->mates($user, $place), true), 404);
        }

        return response($photo->bytes(), 200, ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function dropPhoto(#[CurrentUser] User $user, string $key): JsonResponse
    {
        $photo = CheckPhoto::query()->where('key', $key)->firstOrFail();
        abort_unless(HomeCheck::query()->whereKey($photo->check_id)->value('user_id') === $user->id, 404);
        $photo->delete();

        return response()->json(['ok' => true]);
    }

    /** Only what the buyer chose, and only after a yes. The marks, notes and photos stay private. */
    public function tell(#[CurrentUser] User $user, Request $request, VisitLeads $leads, OpenTimes $times, string $at): JsonResponse
    {
        $place = $this->place($user, $at);
        $id = $place->listingId ?? abort(404);
        $home = $times->home($id) ?? abort(404);
        $input = $request->validate(['agree' => ['accepted'], 'words' => ['nullable', 'string', 'max:600'], 'asks' => ['array', 'max:8'], 'asks.*' => [Rule::in(array_keys(Items::all()))], 'when' => ['nullable', Rule::in(array_keys(self::WHEN))], 'loan' => ['nullable', Rule::in(array_keys(self::LOAN))]], ['agree.accepted' => 'Tick the box first.']);
        $check = $this->mine($user, $place);
        abort_unless($check->exists, 422, 'Look at the home first.');
        $all = Items::all();
        $words = implode("\n", array_filter([
            ['yes' => 'Likes it', 'maybe' => 'Not sure yet', 'no' => 'Not for them'][$check->verdict] ?? null, $check->price === null ? null : 'Price: '.['high' => 'too high', 'right' => 'about right', 'low' => 'low'][$check->price], isset($input['when']) ? 'Wants to buy: '.self::WHEN[$input['when']] : null, isset($input['loan']) ? 'Loan: '.self::LOAN[$input['loan']] : null, $input['words'] ?? null,
            ...array_map(fn (string $key): string => $all[$key][5], array_values($input['asks'] ?? [])),
        ]));
        $asks = ($input['asks'] ?? []) !== [];
        $leads->note($id, ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], $user->id, 'feedback', $words, $this->agreement($home->host), needsAnswer: $asks || $check->verdict === 'yes' || ($input['when'] ?? null) === 'now');
        $check->update(['sent_at' => now()]);

        return response()->json(['ok' => true, 'at' => now()->toIso8601String()]);
    }

    /** Up to four homes beside each other. */
    public function compare(#[CurrentUser] User $user, Request $request): Response
    {
        $checked = HomeCheck::query()->where('user_id', $user->id)->latest('updated_at')->limit(60)->get()->map(fn (HomeCheck $one): string => $one->at())->all();
        $seen = SeenHome::query()->whereNull('listing_id')->where(fn ($any) => $any->where('user_id', $user->id)->orWhereIn('folder_id', $this->folders->open($user)))->latest('id')->limit(60)->pluck('id')->map(fn (mixed $id): string => "s{$id}")->all();
        $known = array_values(array_unique([...$checked, ...$seen, ...array_map(strval(...), $this->folders->homes($user, 60))]));
        $asked = array_filter(explode(',', (string) $request->string('homes')->limit(80, '')), fn (string $one): bool => preg_match('/^s?\d{1,10}$/', $one) === 1);
        $places = [];

        foreach ($known as $one) {
            $place = $this->places->find($user, (string) $one);
            $place === null || $places[" {$one}"] = $place;
        }

        $chosen = array_slice(array_values(array_filter($asked, fn (string $one): bool => isset($places[" {$one}"]))) ?: array_slice(array_map(trim(...), array_keys($places)), 0, 3), 0, 4);
        $rows = [];

        foreach ($chosen as $one) {
            $place = $places[" {$one}"];
            $check = $this->mine($user, $place);
            $rows[] = ['at' => $place->at, 'home' => $place->card, 'isHere' => $place->listingId !== null, 'market' => $place->market, 'mine' => $check->exists ? $this->brief($check) : null, 'others' => $this->others($user, $place)];
        }

        return Inertia::render('tools/compare', [
            'rows' => $rows, 'homes' => array_values(array_map(fn (Place $one): array => ['at' => $one->at, 'address' => $one->card['address'], 'photo' => $one->card['photos'][0] ?? null, 'checked' => in_array($one->at, $checked, true)], $places)),
            'chosen' => $chosen, 'titles' => array_map(fn (array $part): string => $part['title'], Items::PARTS), 'tastes' => array_map(fn (array $one): string => $one[0], Items::TASTES),
        ]);
    }

    private function place(User $user, string $at): Place
    {
        return $this->places->find($user, $at) ?? abort(404);
    }

    private function mine(User $user, Place $place): HomeCheck
    {
        return HomeCheck::query()->firstOrNew(['user_id' => $user->id, ...$place->keys()]);
    }

    /**
     * Only things that we know and rooms that the buyer named. What is empty is left out.
     *
     * @param  array<string, array<string, mixed>>  $sent
     * @return array<string, array<string, mixed>>
     */
    private function items(array $sent): array
    {
        $kept = [];

        foreach ($sent as $key => $one) {
            $isOwn = Items::isOwnRoom((string) $key);

            if (! $isOwn && ! isset(Items::all()[$key])) {
                continue;
            }

            $item = array_filter(['mark' => Items::mark($one['mark'] ?? null), 'note' => trim((string) ($one['note'] ?? '')) ?: null, 'name' => $isOwn ? (trim((string) ($one['name'] ?? '')) ?: 'Room') : null], fn (mixed $value): bool => $value !== null);
            $item === [] || $kept[(string) $key] = $item;
        }

        return $kept;
    }

    /** @return list<array<string, mixed>> what people in the same folder think of it */
    private function others(User $user, Place $place): array
    {
        $mates = $this->places->mates($user, $place);

        return $mates === [] ? [] : array_values(HomeCheck::query()->with(['user:id,name', 'photos'])->where([...$place->keys(), 'is_shown' => true])->whereIn('user_id', $mates)->get()->map(fn (HomeCheck $one): array => ['name' => $one->user->firstName(), ...$this->brief($one)])->all());
    }

    /** @return array<string, mixed> */
    private function brief(HomeCheck $check): array
    {
        return ['score' => $check->score(), 'done' => $check->done(), 'marks' => (object) array_filter(array_map(fn (array $one): int|string|null => $one['mark'] ?? null, $check->items), is_int(...)), 'stars' => $check->stars, 'verdict' => $check->verdict, 'words' => $check->words, 'parts' => $check->parts(), 'tastes' => Items::tastes($check->items), 'bad' => array_map(fn (string $key): string => Items::name($key, $check->items), Items::bad($check->items)), 'photos' => $check->photos->pluck('key')->all()];
    }

    private function agreement(string $host): string
    {
        return "Send my name, email, phone and these words to {$host}. My marks, notes and photos stay private.";
    }
}
