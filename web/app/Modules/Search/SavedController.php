<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Saved homes in folders that can be shared, and saved searches. */
final class SavedController
{
    public function index(#[CurrentUser] User $user): Response
    {
        $folders = Folder::query()->openTo($user)->with(['owner:id,name', 'people:id,name'])->orderBy('id')->get();
        $homes = DB::table('saved_homes')->whereIn('folder_id', $folders->modelKeys())->leftJoin('search_homes', 'search_homes.listing_id', '=', 'saved_homes.listing_id')->leftJoin('users', 'users.id', '=', 'saved_homes.user_id')
            ->orderByDesc('saved_homes.id')->limit(500)->get(['saved_homes.id', 'folder_id', 'saved_homes.listing_id', 'note', 'card', 'users.name as by'])->groupBy('folder_id');
        $searches = SavedSearch::query()->where('user_id', $user->id)->latest('id')->get();
        $new = DB::table('saved_search_homes')->whereIn('search_id', $searches->modelKeys())->where('status', '<>', 'seen')->where('created_at', '>', now()->subDays(7))->selectRaw('search_id, count(*) as total')->groupBy('search_id')->pluck('total', 'search_id');

        return Inertia::render('search/saved', [
            'folders' => $folders->map(fn (Folder $folder): array => [
                'id' => $folder->id, 'name' => $folder->name, 'mine' => $folder->user_id === $user->id, 'owner' => $folder->owner->name, 'people' => $folder->people->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->name]), 'link' => $folder->user_id === $user->id ? url("/saved/join/{$folder->token}") : null,
                // A home that left the market keeps its place here, so nobody wonders where it went.
                'homes' => ($homes[$folder->id] ?? collect())->map(fn (stdClass $one): array => ['id' => $one->id, 'listing' => $one->listing_id, 'note' => $one->note, 'by' => $one->by, 'card' => $one->card === null ? null : json_decode($one->card, true, flags: JSON_THROW_ON_ERROR)])->values(),
            ]),
            'searches' => $searches->map(fn (SavedSearch $one): array => ['id' => $one->id, 'name' => $one->name, 'often' => $one->often, 'link' => '/search?'.http_build_query($one->filters), 'new' => (int) ($new[$one->id] ?? 0), 'sentAt' => $one->sent_at?->toIso8601String()]),
            'often' => SavedSearch::OFTEN,
        ]);
    }

    /** The folders this person can put a home in. */
    public function folders(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json(Folder::query()->openTo($user)->orderBy('id')->limit(60)->get(['id', 'name']));
    }

    /** The heart: saves a home in the first folder, in one of the others or in a new one, or takes it out. */
    public function heart(#[CurrentUser] User $user, Request $request, int $listing): JsonResponse
    {
        $mine = Folder::query()->where('user_id', $user->id)->select('id');

        if (! $request->boolean('on')) {
            DB::table('saved_homes')->whereIn('folder_id', $mine)->where('listing_id', $listing)->delete();

            return response()->json(['saved' => false]);
        }

        abort_unless(DB::table('search_homes')->where('listing_id', $listing)->exists(), 404);
        $input = $request->validate(['folder' => ['nullable', 'integer'], 'name' => ['nullable', 'string', 'max:60']], ['name.max' => 'A shorter name, please: 60 letters at most.']);
        $name = trim((string) ($input['name'] ?? ''));

        if ($name !== '') {
            abort_if(Folder::query()->where('user_id', $user->id)->count() >= 50, 422, 'You have 50 folders. Please remove one first.');
            Folder::firstOf($user);
        }

        $folder = match (true) {
            $name !== '' => Folder::query()->firstOrCreate(['user_id' => $user->id, 'name' => $name]),
            isset($input['folder']) => Folder::query()->openTo($user)->findOrFail((int) $input['folder']),
            default => Folder::firstOf($user),
        };
        DB::table('saved_homes')->insertOrIgnore(['folder_id' => $folder->id, 'listing_id' => $listing, 'user_id' => $user->id, 'created_at' => now()]);

        return response()->json(['saved' => true, 'folder' => $folder->name]);
    }

    public function addFolder(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_if(Folder::query()->where('user_id', $user->id)->count() >= 50, 422, 'You have 50 folders. Please remove one first.');
        Folder::firstOf($user);
        Folder::query()->create(['user_id' => $user->id, ...$request->validate(['name' => ['required', 'string', 'max:60']])]);

        return back()->with('message', 'Folder added.');
    }

    public function removeFolder(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $folder = Folder::query()->openTo($user)->findOrFail($id);
        // A guest leaves. Only the owner deletes.
        $folder->user_id === $user->id ? $folder->delete() : $folder->people()->detach($user->id);

        return back()->with('message', $folder->user_id === $user->id ? 'Folder removed.' : 'You left the folder.');
    }

    public function changeHome(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $home = $this->home($user, $id);
        $input = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:300'], 'folder' => ['sometimes', 'integer']]);

        if (isset($input['folder'])) {
            $to = Folder::query()->openTo($user)->whereKey((int) $input['folder'])->firstOrFail();

            // Already in that folder: one copy is enough.
            if (DB::table('saved_homes')->where(['folder_id' => $to->id, 'listing_id' => $home->listing_id])->where('id', '<>', $id)->exists()) {
                $this->drop($home);
            } else {
                DB::table('saved_homes')->where('id', $id)->update(['folder_id' => $to->id]);
            }
        } else {
            DB::table('saved_homes')->where('id', $id)->update(['note' => $input['note'] ?? null]);
        }

        return back()->with('message', 'Saved.');
    }

    public function removeHome(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->drop($this->home($user, $id));

        return back();
    }

    public function join(#[CurrentUser] User $user, string $token): RedirectResponse
    {
        $folder = Folder::query()->where('token', $token)->firstOrFail();

        if ($folder->user_id !== $user->id) {
            abort_if($folder->people()->count() >= 20, 422, 'This folder is full.');
            $folder->people()->syncWithoutDetaching([$user->id => ['created_at' => now()]]);
        }

        return redirect('/saved')->with('message', "You can see {$folder->name} now.");
    }

    /** Removes one person, and makes a new link so the old one cannot bring them back. */
    public function removePerson(#[CurrentUser] User $user, int $id, int $person): RedirectResponse
    {
        $folder = Folder::query()->where('user_id', $user->id)->findOrFail($id);
        $folder->people()->detach($person);
        $folder->update(['token' => Str::random(32)]);

        return back()->with('message', 'They can no longer see this folder.');
    }

    public function saveSearch(#[CurrentUser] User $user, Request $request, Alerts $alerts, PostgresEngine $engine): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120'], 'often' => ['required', Rule::in(array_keys(SavedSearch::OFTEN))], 'filters' => ['required', 'array']]);
        $filters = Filters::from($input['filters']);

        if (DB::query()->fromSub($engine->query($filters)->select('listing_id')->limit(SavedSearch::MOST + 1), 'found')->count() > SavedSearch::MOST) {
            throw ValidationException::withMessages(['name' => 'This search finds more than 5,000 homes. Add a suburb or a price first.']);
        }

        abort_if(SavedSearch::query()->where('user_id', $user->id)->count() >= 50, 422, 'You have 50 saved searches. Please remove one first.');
        $alerts->save($user, $filters, $input['name'], $input['often']);

        return back()->with('message', $input['often'] === 'never' ? 'Search saved.' : 'Search saved. We will email you when a new home fits.');
    }

    public function changeSearch(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        SavedSearch::query()->where('user_id', $user->id)->findOrFail($id)->update($request->validate(['often' => ['required', Rule::in(array_keys(SavedSearch::OFTEN))]]));

        return back()->with('message', 'Saved.');
    }

    public function removeSearch(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        SavedSearch::query()->where('user_id', $user->id)->findOrFail($id)->delete();

        return back()->with('message', 'Search removed.');
    }

    /** From the email, without signing in. The signature proves the link is ours. */
    public function stop(int $id): Response
    {
        $search = SavedSearch::query()->find($id);
        $search?->update(['often' => 'never']);

        return Inertia::render('search/stopped', ['name' => $search?->name]);
    }

    private function home(User $user, int $id): stdClass
    {
        return DB::table('saved_homes')->where('id', $id)->whereIn('folder_id', Folder::query()->openTo($user)->select('id'))->first() ?? abort(404);
    }

    private function drop(stdClass $home): void
    {
        DB::table('saved_homes')->where('id', $home->id)->delete();
    }
}
