<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Search\Contracts\SharedFolders;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The check of a home on a phone, and homes beside each other. */
final class ChecksController
{
    public function __construct(private readonly PublicHomes $homes, private readonly SharedFolders $folders) {}

    public function show(#[CurrentUser] User $user, OpenTimes $times, int $id): Response
    {
        $home = $this->homes->find($id) ?? abort(404);
        $check = $this->mine($user, $id)->load('photos');

        return Inertia::render('tools/check', [
            'home' => $home->card, 'market' => $home->market, 'parts' => array_map(fn (array $part): array => ['title' => $part['title'], 'items' => array_map(fn (array $one): array => ['name' => $one[0], 'ask' => $one[1]], $part['items'])], Items::PARTS),
            'check' => [...$check->only(['stars', 'verdict', 'price', 'words', 'is_shown', 'version']), 'items' => (object) $check->items, 'photos' => $check->photos->map(fn (CheckPhoto $one): array => ['key' => $one->key, 'item' => $one->item])->all(), 'sentAt' => $check->sent_at?->toIso8601String()],
            'agreement' => $this->agreement($times->home($id)->host ?? 'the agent'), 'mayTell' => $home->agentId !== null || $home->ownerId !== null, 'others' => $this->others($user, $id),
        ]);
    }

    /** Saves everything at once. A save that waited on the phone never takes the place of a newer one. */
    public function save(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $this->homes->find($id) ?? abort(404);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'items' => ['present', 'array', 'max:40'], 'items.*.mark' => ['nullable', Rule::in(['good', 'okay', 'bad'])], 'items.*.note' => ['nullable', 'string', 'max:300'],
            'stars' => ['nullable', 'integer', 'between:1,5'], 'verdict' => ['nullable', Rule::in(['yes', 'maybe', 'no'])], 'price' => ['nullable', Rule::in(['low', 'right', 'high'])], 'words' => ['nullable', 'string', 'max:2000'], 'is_shown' => ['required', 'boolean'],
        ]);
        $check = $this->mine($user, $id);

        if ($check->exists && $check->version > $input['version']) {
            return response()->json(['ok' => true, 'version' => $check->version]);
        }

        $check->fill([...$input, 'items' => array_filter(array_intersect_key($input['items'], Items::all()), fn (array $one): bool => filled($one['mark'] ?? null) || filled($one['note'] ?? null))])->save();
        $this->folders->keep($user, $id);

        return response()->json(['ok' => true, 'version' => $check->version]);
    }

    public function addPhoto(#[CurrentUser] User $user, Request $request, PictureMaker $pictures, int $id): JsonResponse
    {
        $this->homes->find($id) ?? abort(404);
        $input = $request->validate(['key' => ['required', 'uuid'], 'item' => ['nullable', Rule::in(array_keys(Items::all()))], 'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:20480']], ['photo.mimes' => 'Use a photo.', 'photo.max' => 'Use a photo under 20 MB.']);
        $check = $this->mine($user, $id);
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
        abort_unless($check->user_id === $user->id || $check->is_shown && in_array($check->user_id, $this->folders->mates($user, $check->listing_id), true), 404);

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
    public function tell(#[CurrentUser] User $user, Request $request, VisitLeads $leads, OpenTimes $times, int $id): JsonResponse
    {
        $home = $times->home($id) ?? abort(404);
        $input = $request->validate(['agree' => ['accepted'], 'words' => ['nullable', 'string', 'max:600'], 'asks' => ['array', 'max:8'], 'asks.*' => [Rule::in(array_keys(Items::all()))]], ['agree.accepted' => 'Tick the box first.']);
        $check = $this->mine($user, $id);
        abort_unless($check->exists, 422, 'Look at the home first.');
        $all = Items::all();
        $words = implode("\n", array_filter([
            ['yes' => 'Likes it', 'maybe' => 'Not sure yet', 'no' => 'Not for them'][$check->verdict] ?? null, $check->price === null ? null : 'Price: '.['high' => 'too high', 'right' => 'about right', 'low' => 'low'][$check->price], $input['words'] ?? null,
            ...array_map(fn (string $key): string => $all[$key][1], array_values($input['asks'] ?? [])),
        ]));
        $asks = ($input['asks'] ?? []) !== [];
        $leads->note($id, ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], $user->id, 'feedback', $words, $this->agreement($home->host), needsAnswer: $asks || $check->verdict === 'yes');
        $check->update(['sent_at' => now()]);

        return response()->json(['ok' => true, 'at' => now()->toIso8601String()]);
    }

    /** Up to four homes beside each other. */
    public function compare(#[CurrentUser] User $user, Request $request, Duty $duty): Response
    {
        $saved = $this->folders->homes($user, 60);
        $checked = HomeCheck::query()->where('user_id', $user->id)->latest('updated_at')->limit(60)->pluck('listing_id')->all();
        $known = array_values(array_unique([...$checked, ...$saved]));
        $asked = array_map(intval(...), array_filter(explode(',', (string) $request->string('homes')->limit(60, '')), ctype_digit(...)));
        $ids = array_slice(array_values(array_intersect($asked, $known)) ?: $known, 0, 4);
        $some = [];
        $cards = [];

        foreach ($known as $id) {
            $home = $this->homes->find($id);

            if ($home !== null) {
                $cards[$id] = $home;
                $some[] = ['id' => $id, 'address' => $home->card['address'], 'checked' => in_array($id, $checked, true)];
            }
        }

        $rows = [];

        foreach (array_intersect($ids, array_keys($cards)) as $id) {
            $home = $cards[$id];
            $check = $this->mine($user, $id);
            $rows[] = [
                'home' => $home->card, 'market' => $home->market, 'mine' => $check->exists ? $this->brief($check) : null, 'others' => $this->others($user, $id),
                // Only from a price that the page shows, and only for a sale.
                'duty' => $home->market === 'buy' && $home->price !== null && str_contains((string) $home->card['price'], number_format($home->price)) ? $duty->of($home->state, $home->price, 'live')['sum'] : null,
            ];
        }

        return Inertia::render('tools/compare', ['rows' => $rows, 'homes' => $some, 'chosen' => array_column(array_column($rows, 'home'), 'id'), 'titles' => array_map(fn (array $part): string => $part['title'], Items::PARTS)]);
    }

    private function mine(User $user, int $id): HomeCheck
    {
        return HomeCheck::query()->firstOrNew(['user_id' => $user->id, 'listing_id' => $id]);
    }

    /** @return list<array<string, mixed>> what people in the same folder think of it */
    private function others(User $user, int $id): array
    {
        $mates = $this->folders->mates($user, $id);

        return $mates === [] ? [] : array_values(HomeCheck::query()->with(['user:id,name', 'photos'])->where(['listing_id' => $id, 'is_shown' => true])->whereIn('user_id', $mates)->get()->map(fn (HomeCheck $one): array => ['name' => $one->user->firstName(), ...$this->brief($one)])->all());
    }

    /** @return array<string, mixed> */
    private function brief(HomeCheck $check): array
    {
        $all = Items::all();

        return ['score' => Items::score($check->items), 'stars' => $check->stars, 'verdict' => $check->verdict, 'words' => $check->words, 'parts' => $check->parts(), 'bad' => array_map(fn (string $key): string => $all[$key][0], $check->bad()), 'photos' => $check->photos->pluck('key')->all()];
    }

    private function agreement(string $host): string
    {
        return "Send my name, email, phone and these words to {$host}. My marks, notes and photos stay private.";
    }
}
