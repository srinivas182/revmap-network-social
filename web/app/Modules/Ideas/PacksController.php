<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\StaffArea;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The file that goes to whoever fixes things. A person reads what leaves first. */
final class PacksController
{
    private const MOST = 25;

    public function __construct(private readonly CurrentRole $current, private readonly WorkPack $packs) {}

    public function create(Request $request): Response|RedirectResponse
    {
        $ids = array_slice(array_values(array_filter(array_map(intval(...), explode(',', (string) $request->query('ids'))))), 0, self::MOST);
        $ideas = $this->open()->with('user')->when($ids !== [], fn (Builder $query) => $query->whereKey($ids))
            // Without a choice: the ten with the highest score, and never a security report by itself.
            ->when($ids === [], fn (Builder $query) => $query->whereNotNull('score')->where('kind', '<>', 'security')->limit(10))->orderByRaw('score desc nulls last')->orderBy('id')->get();

        if ($ideas->isEmpty()) {
            return redirect('/admin/ideas')->with('message', 'Choose something first, or give it a score.');
        }

        return Inertia::render('ideas/pack', ['items' => $ideas->map(fn (Idea $one): array => ['id' => $one->id, 'kind' => $one->kind, 'score' => $one->score, 'why' => $one->score_why, 'page' => $one->page, 'hasPicture' => $one->picture !== null, 'isPrivate' => $one->isPrivate(), ...$this->packs->draft($one)])->values()]);
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['items' => ['required', 'array', 'min:1', 'max:'.self::MOST], 'items.*.id' => ['required', 'integer', 'distinct'], 'items.*.title' => ['required', 'string', 'max:200'], 'items.*.words' => ['required', 'string', 'max:20000'], 'items.*.picture' => ['required', 'boolean'], 'read' => ['accepted']], ['read.accepted' => 'Read it once, then tick the box.']);
        /** @var list<array{id: int|string, title: string, words: string, picture: bool|int|string}> $items */
        $items = $input['items'];
        $texts = [];

        foreach ($items as $one) {
            $texts[(int) $one['id']] = ['title' => $one['title'], 'words' => $one['words'], 'picture' => (bool) $one['picture']];
        }

        $ideas = $this->open()->with('user')->whereKey(array_keys($texts))->orderByRaw('score desc nulls last')->orderBy('id')->get();
        abort_if($ideas->count() !== count($texts), 404);
        $pack = $this->packs->make($ideas, $texts, $user);

        return redirect('/admin/ideas')->with('message', "Work pack {$pack->id} is ready to download.");
    }

    public function download(int $id): HttpResponse
    {
        $pack = Pack::query()->when($this->current->get()?->can(StaffArea::Health) !== true, fn (Builder $query) => $query->where('is_private', false))->findOrFail($id);

        return response($this->packs->open($pack), 200, ['Content-Type' => 'application/zip', 'Content-Disposition' => "attachment; filename=\"SRE work pack {$pack->id}.zip\"", 'Cache-Control' => 'no-store']);
    }

    /** @return Builder<Idea> */
    private function open(): Builder
    {
        return Idea::query()->whereNull('first_id')->whereNotIn('step', ['live', 'notnow'])->when($this->current->get()?->can(StaffArea::Health) !== true, fn (Builder $query) => $query->where('kind', '<>', 'security'));
    }
}
