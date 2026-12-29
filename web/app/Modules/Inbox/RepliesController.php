<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RepliesController
{
    public function __construct(private readonly CurrentRole $current, private readonly Replies $replies) {}

    public function index(#[CurrentUser] User $user): Response
    {
        return Inertia::render('inbox/replies', ['replies' => $this->replies->of($user, $this->agency())->orderBy('title')->get()->map(fn (SavedReply $one): array => ['id' => $one->id, 'title' => $one->title, 'words' => $one->words, 'isShared' => $one->agency_id !== null, 'used' => $one->used, 'mayChange' => $one->user_id === $user->id || $this->maySharedChange()]), 'blanks' => Replies::BLANKS, 'mayShare' => $this->maySharedChange()]);
    }

    public function save(#[CurrentUser] User $user, Request $request, ?int $id = null): RedirectResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'min:3', 'max:60'], 'words' => ['bail', 'required', 'string', 'max:2000', function (string $field, string $value, Closure $fail): void {
            preg_match_all('/\{([^}]*)\}/', $value, $found);
            $bad = array_diff($found[1], array_keys(Replies::BLANKS));
            $bad === [] || $fail('We do not know {'.reset($bad).'}. Use the buttons to add a blank.');
        }], 'shared' => ['required', 'boolean']]);
        $isShared = (bool) $input['shared'] && $this->maySharedChange();
        $owner = ['user_id' => $isShared ? null : $user->id, 'agency_id' => $isShared ? $this->agency() : null];

        if ($id === null) {
            abort_if($this->replies->of($user, $this->agency())->count() >= 100, 422, 'That is enough saved replies.');
            SavedReply::query()->create(['title' => $input['title'], 'words' => $input['words'], ...$owner]);
        } else {
            $this->mine($user, $id)->update(['title' => $input['title'], 'words' => $input['words'], ...$owner]);
        }

        return back()->with('message', 'Saved.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $this->mine($user, $id)->delete();

        return back()->with('message', 'Removed.');
    }

    private function mine(User $user, int $id): SavedReply
    {
        $reply = $this->replies->of($user, $this->agency())->whereKey($id)->firstOrFail();
        abort_unless($reply->user_id === $user->id || $this->maySharedChange(), 403);

        return $reply;
    }

    private function agency(): ?int
    {
        return $this->current->get()?->agencyId;
    }

    /** The replies of the whole agency belong to the owner and office staff. */
    private function maySharedChange(): bool
    {
        return $this->agency() !== null && in_array($this->current->get()?->role, [Role::Agency, Role::Staff], true);
    }
}
