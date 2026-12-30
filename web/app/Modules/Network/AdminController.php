<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Models\User;
use App\Modules\People\Contracts\Faces;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The network as SRE sees it: who brought a person, up to the first one, and everybody under them. */
final class AdminController
{
    private const BRANCH = 20;

    public function __construct(private readonly Family $family, private readonly Faces $faces) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('search')->limit(80, ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $person = $request->integer('person') > 0 ? User::query()->where('is_group', false)->find($request->integer('person')) : null;
        $found = $search === '' ? [] : User::query()->where('is_group', false)->where(fn ($any) => $any->whereLike('name', $like)->orWhereLike('email', $like)->orWhere('share_code', mb_strtoupper($search)))->orderBy('name')->limit(20)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        // Without a search, the ones who brought the most people. That is where a tree is worth a look.
        $most = $search !== '' || $person !== null ? [] : User::query()->toBase()->whereNotNull('introduced_by')->where('is_group', false)->groupBy('introduced_by')->orderByRaw('count(*) desc')->orderBy('introduced_by')->limit(20)->pluck('introduced_by')->map(fn (mixed $id): int => (int) $id)->all();
        $levels = $person === null ? [] : $this->family->levels($person->id);

        return Inertia::render('network/admin', [
            'search' => $search, 'found' => $this->nodes(array_values($found)), 'most' => $this->nodes(array_values($most)),
            'person' => $person === null ? null : $this->nodes([$person->id])[0] ?? null, 'above' => $person === null ? [] : $this->nodes($this->family->above($person->id)),
            'levels' => $person === null ? [] : array_map(fn (int $level): int => $levels[$level] ?? 0, range(1, Family::DEPTH)), 'first' => $person === null ? null : $this->under($person->id, 0),
        ]);
    }

    public function branch(Request $request, int $id): JsonResponse
    {
        return response()->json($this->under(User::query()->findOrFail($id)->id, max(0, $request->integer('after'))));
    }

    /** @return array{people: list<array<string, mixed>>, more: int} */
    private function under(int $parent, int $after): array
    {
        $ids = array_values($this->family->direct($parent)->orderBy('created_at')->orderBy('id')->offset($after)->limit(self::BRANCH)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());

        return ['people' => $this->nodes($ids), 'more' => max(0, $this->family->direct($parent)->count() - $after - count($ids))];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>> in the same order, with the full name
     */
    private function nodes(array $ids): array
    {
        $faces = $this->faces->of($ids);
        $people = User::query()->whereKey($ids)->get(['id', 'name', 'email', 'created_at'])->keyBy('id');
        $brought = $this->family->brought($ids);

        return array_values(array_map(fn (int $id): array => ['id' => $id, ...$faces[$id], 'name' => $people[$id]->name, 'email' => $people[$id]->email, 'link' => "/admin/people/{$id}", 'level' => 0, 'thread' => null, 'at' => CarbonImmutable::parse($people[$id]->created_at)->toIso8601String(), 'brought' => $brought[$id] ?? 0],
            array_filter($ids, fn (int $id): bool => isset($faces[$id], $people[$id]))));
    }
}
