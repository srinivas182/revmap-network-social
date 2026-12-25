<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Sellers\Contracts\HomeOwners;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The seller of a home picks a group, and what people see. */
final class GiftController
{
    public function __construct(private readonly Gifts $gifts, private readonly HomeOwners $owners, private readonly Ledger $ledger) {}

    public function show(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        abort_unless($this->owners->sells($user->id, $id), 404);
        $gift = Gift::query()->with('group')->find($id);
        $words = trim((string) $request->string('find')->limit(60, ''));
        $like = '%'.addcslashes($words, '%_\\').'%';
        $found = Group::query()->where('status', 'live')->whereNotNull('page')->when($words !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereRaw("page->>'suburb' ilike ?", [$like])))->orderByDesc('by_sre')->orderBy('name')->limit(20)->get();

        return response()->json([
            'open' => $this->gifts->isOpen(), 'cents' => $gift->promised ?? $this->gifts->sum(app(OwnerHomes::class)->package($id)), 'gift' => $gift === null ? null : ['group' => $gift->group_id, 'name' => $gift->group->name, 'slug' => $gift->group->slug(), 'shows' => $gift->shows, 'status' => $gift->status, 'given' => $gift->given, 'raised' => max(0, $this->ledger->earned($gift->group->account_id))],
            'groups' => $found->map(fn (Group $one): array => ['id' => $one->id, 'name' => $one->name, 'suburb' => $one->page['suburb'] ?? null, 'aim' => $one->page['aim'] ?? null, 'raised' => max(0, $this->ledger->earned($one->account_id))]),
        ]);
    }

    public function update(#[CurrentUser] User $user, Request $request, OwnerHomes $homes, int $id): JsonResponse
    {
        abort_unless($this->owners->sells($user->id, $id) && $this->gifts->isOpen(), 404);
        $input = $request->validate(['group' => ['nullable', 'integer'], 'shows' => ['required', Rule::in(['total', 'name', 'private'])]]);
        $group = $input['group'] === null ? null : (Group::query()->where('status', 'live')->find((int) $input['group']) ?? throw ValidationException::withMessages(['group' => 'Choose a group from the list.']));
        $this->gifts->choose($id, $homes->package($id), $group, $input['shows'], $user);

        return $this->show($user, $request, $id);
    }
}
