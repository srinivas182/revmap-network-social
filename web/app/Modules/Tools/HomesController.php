<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Listings\Contracts\TypedAddress;
use App\Modules\Records\Contracts\OwnHomes;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Support\StreetName;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Every home that somebody looks at, also the ones that are not on SRE. */
final class HomesController
{
    private const MOST = 200;

    public function __construct(private readonly Places $places, private readonly SharedFolders $folders, private readonly OwnHomes $own) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $checks = HomeCheck::query()->where('user_id', $user->id)->latest('updated_at')->limit(self::MOST)->get()->keyBy(fn (HomeCheck $one): string => $one->at());
        $seen = SeenHome::query()->whereNull('listing_id')->where(fn ($any) => $any->where('user_id', $user->id)->orWhereIn('folder_id', $this->folders->open($user)))->latest('id')->limit(self::MOST)->get()->map(fn (SeenHome $one): string => "s{$one->id}")->all();
        $saved = array_map(strval(...), $this->folders->homes($user, 60));
        $homes = [];

        foreach (array_slice(array_values(array_unique([...$checks->keys()->all(), ...$seen, ...$saved])), 0, self::MOST) as $at) {
            $place = $this->places->find($user, (string) $at);

            if ($place !== null) {
                $check = $checks->get((string) $at);
                $homes[] = ['at' => $place->at, 'card' => $place->card, 'isHere' => $place->listingId !== null, 'market' => $place->market, 'score' => $check?->score(), 'done' => $check?->done() ?? 0, 'verdict' => $check?->verdict, 'lookedAt' => $check?->updated_at->toIso8601String()];
            }
        }

        return Inertia::render('tools/homes', ['homes' => $homes, 'folders' => $this->folders->choices($user), 'own' => $this->missing($user)]);
    }

    /** The home where they live now, from their Property Card, so a new home has something to beat. Nobody else sees it. */
    public function own(#[CurrentUser] User $user, int $card): RedirectResponse
    {
        $home = $this->own->of($user)[$card] ?? abort(404);
        $seen = SeenHome::query()->firstOrCreate(['user_id' => $user->id, 'card_id' => $card], ['address' => $home['address'], 'plain' => "own {$card}", 'suburb' => $home['suburb'], 'state' => $home['state'], 'postcode' => $home['postcode']]);

        return redirect("/home-check/s{$seen->id}");
    }

    /** @return list<array{id: int, address: string, photo: string|null}> own homes that are not beside the others yet */
    private function missing(User $user): array
    {
        $there = SeenHome::query()->where('user_id', $user->id)->whereNotNull('card_id')->pluck('card_id')->all();

        return array_values(array_map(fn (array $one): array => ['id' => $one['id'], 'address' => $one['address'], 'photo' => $one['photo']], array_filter($this->own->of($user), fn (array $one): bool => ! in_array($one['id'], $there, true))));
    }

    public function add(#[CurrentUser] User $user, Request $request, PublicHomes $homes): RedirectResponse
    {
        $input = $request->validate([
            'unit' => ['nullable', 'string', 'max:20'], 'street_number' => ['required', 'string', 'max:20'], 'street' => ['required', 'string', 'max:80', new StreetName], 'suburb' => ['required', 'string', 'max:100'], 'state' => ['required', Rule::in(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'])], 'postcode' => ['required', 'digits:4'],
            'link' => $this->link(), 'folder' => ['nullable', 'integer'], 'name' => ['nullable', 'string', 'max:60'],
        ], ['street_number.required' => 'Type the number of the house.', 'street.required' => 'Type the street.', 'suburb.required' => 'Choose the suburb.', 'link.*' => 'This is not a link. It starts with https://']);
        $address = ($input['unit'] ?? '' ? "{$input['unit']}/" : '')."{$input['street_number']} {$input['street']}, {$input['suburb']} {$input['state']} {$input['postcode']}";
        $here = $homes->at($address);

        if ($here !== null) {
            $this->folders->keep($user, $here);

            return redirect("/home-check/{$here}")->with('message', 'This home is on SRE, so its photos and facts are here already.');
        }

        $plain = mb_substr(TypedAddress::plain($address)." {$input['state']}", 0, 190);
        $mine = SeenHome::query()->where(['user_id' => $user->id, 'plain' => $plain])->first();

        if ($mine !== null) {
            return redirect("/home-check/s{$mine->id}");
        }

        abort_if(SeenHome::query()->where('user_id', $user->id)->count() >= self::MOST, 422, 'You have 200 homes here. Please remove one first.');
        $folder = $this->folders->choose($user, isset($input['folder']) ? (int) $input['folder'] : null, $input['name'] ?? null);
        $folder === null && throw ValidationException::withMessages(['folder' => 'You cannot add to this folder. Please choose another one.']);
        $seen = SeenHome::query()->create(['user_id' => $user->id, 'folder_id' => $folder, 'address' => mb_substr($address, 0, 190), 'plain' => $plain, 'suburb' => $input['suburb'], 'state' => $input['state'], 'postcode' => $input['postcode'], 'link' => $input['link'] ?? null]);

        return redirect("/home-check/s{$seen->id}");
    }

    /** What the buyer knows about the home. Only the person who added it changes this. */
    public function update(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $seen = SeenHome::query()->where('user_id', $user->id)->whereNull('card_id')->findOrFail($id);
        $input = $request->validate(['link' => $this->link(), 'price' => ['nullable', 'string', 'max:60'], 'beds' => ['nullable', 'integer', 'between:0,30'], 'baths' => ['nullable', 'integer', 'between:0,30'], 'cars' => ['nullable', 'integer', 'between:0,30'], 'land' => ['nullable', 'integer', 'between:1,100000000'], 'folder' => ['nullable', 'integer'], 'name' => ['nullable', 'string', 'max:60']], ['link.*' => 'This is not a link. It starts with https://']);

        if (isset($input['folder']) && (int) $input['folder'] !== $seen->folder_id || filled($input['name'] ?? null)) {
            $folder = $this->folders->choose($user, isset($input['folder']) ? (int) $input['folder'] : null, $input['name'] ?? null);
            $folder === null && throw ValidationException::withMessages(['folder' => 'You cannot add to this folder. Please choose another one.']);
            $seen->folder_id = $folder;
        }

        $seen->fill(array_intersect_key($input, array_flip(['link', 'price', 'beds', 'baths', 'cars', 'land'])))->save();

        return back()->with('message', 'Saved.');
    }

    public function remove(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        SeenHome::query()->where('user_id', $user->id)->findOrFail($id)->remove();

        return redirect('/my-homes')->with('message', 'The home is removed, with your marks and photos.');
    }

    /** @return list<string> only a link to a website; anything else, such as javascript:, is refused */
    private function link(): array
    {
        return ['nullable', 'string', 'max:500', 'url:http,https'];
    }
}
