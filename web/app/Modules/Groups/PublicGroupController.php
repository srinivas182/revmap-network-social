<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Places\Contracts\PlaceFinder;
use App\Modules\Places\Contracts\Suburb;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The public pages of groups, and joining one as a supporter. */
final class PublicGroupController
{
    public function __construct(private readonly Ledger $ledger, private readonly FileStore $files) {}

    public function index(Request $request): Response
    {
        $words = mb_substr(trim((string) $request->query('find')), 0, 60);
        $like = '%'.addcslashes($words, '%_\\').'%';
        $rows = Group::query()->where('status', 'live')->whereNotNull('page')->when($words !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereRaw("page->>'suburb' ilike ?", [$like])))->withCount(['people as supporters' => fn (Builder $one) => $one->where('status', 'active')])->orderByDesc('supporters')->orderBy('id')->simplePaginate(24)->withQueryString();

        return Inertia::render('groups/all', ['find' => $words, 'groups' => array_map(fn (Group $one): array => $this->card($one, (int) $one->getAttribute('supporters')), $rows->items()), 'older' => $rows->nextPageUrl(), 'newer' => $rows->previousPageUrl()])
            ->withViewData($this->seo('Community groups', 'Clubs, schools and charities that raise money when people share homes on Social Real Estate.', '/groups', null));
    }

    /** Where the groups are, for the map of homes. Groups of one suburb share a sign. */
    public function places(PlaceFinder $places): JsonResponse
    {
        return new JsonResponse(Cache::remember('groups.places', 300, function () use ($places): array {
            $groups = Group::query()->where('status', 'live')->whereNotNull('page')->withCount(['people as supporters' => fn (Builder $one) => $one->where('status', 'active')])->orderByDesc('supporters')->orderBy('id')->limit(500)->get()->filter(fn (Group $one): bool => filled($one->page['suburb'] ?? null));
            $known = $places->called(array_values(array_unique($groups->map(fn (Group $one): string => self::suburb((string) ($one->page['suburb'] ?? ''))['name'])->all())));
            $signs = [];

            foreach ($groups as $one) {
                $typed = self::suburb((string) ($one->page['suburb'] ?? ''));
                $place = array_find($known, fn (Suburb $place): bool => mb_strtolower($place->name) === mb_strtolower($typed['name']) && ($typed['state'] === null || $place->state === $typed['state']) && ($typed['postcode'] === null || $place->postcode === $typed['postcode']));

                if ($place !== null) {
                    $signs[$place->slug] ??= ['lat' => $place->lat, 'lng' => $place->lng, 'suburb' => $place->name, 'groups' => []];
                    $signs[$place->slug]['groups'][] = ['name' => $one->name, 'slug' => $one->slug(), 'aim' => $one->page['aim'] ?? null, 'picture' => $this->picture($one, 's'), 'supporters' => (int) $one->getAttribute('supporters')];
                }
            }

            return array_values($signs);
        }));
    }

    /** @return array{name: string, state: string|null, postcode: string|null} from "Torquay", "Torquay VIC" or "Torquay, VIC 3228" */
    private static function suburb(string $typed): array
    {
        preg_match('/^(.+?)[,\s]*(?:\b(VIC|NSW|QLD|SA|WA|TAS|NT|ACT)\b)?[,\s]*(\d{4})?$/i', Str::squish($typed), $part);

        return ['name' => trim($part[1] ?? $typed), 'state' => ($part[2] ?? '') === '' ? null : Str::upper($part[2]), 'postcode' => ($part[3] ?? '') === '' ? null : $part[3]];
    }

    public function show(Request $request, ShareTrail $trail, HomeLists $lists, string $slug): Response|RedirectResponse
    {
        $group = Group::query()->where('status', 'live')->whereNotNull('page')->findOrFail((int) Str::afterLast($slug, '-'));

        if ($slug !== $group->slug()) {
            return redirect()->to("/groups/{$group->slug()}", 301);
        }

        $people = $group->people()->with('user:id,name')->where('status', 'active')->orderBy('since')->get();
        $me = $people->firstWhere('user_id', $request->user()?->getAuthIdentifier());
        $numbers = $trail->numbers($group->account_id);

        return Inertia::render('groups/show', [
            'group' => [...$this->card($group, $people->count()), 'cause' => $group->page['cause'] ?? '', 'since' => $group->live_at?->toIso8601String(), 'abn' => $group->abn, 'legal' => $group->legal_name, 'give' => $group->page['give'] ?? null],
            // Only people who said yes, with the first letter of their family name.
            'supporters' => ['total' => $people->count(), 'names' => $people->where('is_shown', true)->map(fn (Person $one): string => $one->user === null ? '' : trim($one->user->firstName().' '.mb_substr((string) Str::afterLast($one->user->name, ' '), 0, 1)).'.')->filter()->values()->take(60)],
            'numbers' => ['links' => $numbers['links'], 'people' => $numbers['people'], 'sold' => Gift::query()->where(['group_id' => $group->id, 'status' => 'given'])->count()], 'homes' => array_slice($lists->some($trail->homes($group->account_id, 24)), 0, 8),
            'me' => $me === null ? null : ['role' => $me->role, 'isShown' => $me->is_shown], 'signedIn' => $request->user() !== null,
        ])->withViewData($this->seo($group->name, $group->page['cause'] ?? '', "/groups/{$slug}", $this->picture($group, 'm')));
    }

    /** Joins or leaves. Links that someone made for the group stay with the group. */
    public function support(#[CurrentUser] User $user, Request $request, GroupAccounts $accounts, int $id): RedirectResponse
    {
        $group = Group::query()->where('status', 'live')->findOrFail($id);
        $input = $request->validate(['on' => ['required', 'boolean'], 'shown' => ['nullable', 'boolean']]);
        $mine = $group->people()->where('user_id', $user->id)->first();

        if (! $input['on']) {
            abort_if($mine?->role === 'manager', 409, 'Ask another manager to remove you.');
            $mine?->delete();

            return back()->with('message', "You no longer support {$group->name}. Links you shared before stay with the group.");
        }

        $mine === null ? $group->people()->create(['user_id' => $user->id, 'role' => 'supporter', 'status' => 'active', 'is_shown' => $input['shown'] ?? false, 'since' => now()]) : $mine->update(['is_shown' => $input['shown'] ?? $mine->is_shown]);
        $mine === null && $accounts->choose($user, $group->id);

        return back()->with('message', $mine === null ? "Thank you. What you share now counts for {$group->name}. You can change that each time." : 'Saved.');
    }

    /** @return array<string, mixed> */
    private function card(Group $one, int $supporters): array
    {
        return ['id' => $one->id, 'name' => $one->name, 'slug' => $one->slug(), 'suburb' => $one->page['suburb'] ?? null, 'aim' => $one->page['aim'] ?? null, 'goal' => $one->page['goal'] ?? null, 'raised' => max(0, $this->ledger->earned($one->account_id)), 'picture' => $this->picture($one, 'm'), 'supporters' => $supporters];
    }

    private function picture(Group $one, string $size): ?string
    {
        $picture = $one->page['picture'] ?? null;

        return $picture === null ? null : $this->files->url($picture['place'], "{$picture['path']}-{$size}.webp");
    }

    /** @return array{seo: array<string, mixed>} */
    private function seo(string $title, string $words, string $path, ?string $picture): array
    {
        return ['seo' => ['title' => $title, 'description' => Str::limit((string) preg_replace('/\s+/', ' ', $words), 158), 'url' => url($path), 'picture' => url($picture ?? '/brand/logo.webp'), 'list' => true, 'data' => []]];
    }
}
