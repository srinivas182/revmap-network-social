<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
