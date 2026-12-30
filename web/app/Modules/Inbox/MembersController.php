<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Faces;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Writing to a member you do not know yet: choose a role, find the person, send one message. */
final readonly class MembersController
{
    private const MOST = 20;

    public function __construct(private Faces $faces, private Talks $talks, private AgencyDirectory $agencies) {}

    /** Names and roles only. Nobody ever sees an email or a phone number here. */
    public function find(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $role = Role::tryFrom((string) $request->query('role'));
        abort_if($role === null || $role === Role::Admin, 422);
        $words = trim((string) $request->string('q')->limit(40, ''));
        $closed = DB::table('chat_closed')->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all();
        $ids = $this->faces->find($role, $words, array_values([$user->id, ...$closed]), self::MOST);
        // Two people can have one name. The member code belongs to one person only.
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $words));
        $known = strlen($code) !== 8 ? [] : User::query()->where('share_code', $code)->where('is_staff', false)->whereNull('suspended_at')->whereNull('closes_at')->whereNotIn('id', [$user->id, ...$closed])->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $ids = array_values(array_unique([...$known, ...$ids]));

        return response()->json($this->cards($user, $ids));
    }

    /** One person, for a chat button on another page. */
    public function one(#[CurrentUser] User $user, int $id): JsonResponse
    {
        return response()->json($this->cards($user, [$id])[0] ?? abort(404));
    }

    public function write(#[CurrentUser] User $user, Request $request, Conversations $talks, int $id): RedirectResponse|JsonResponse
    {
        $words = trim((string) $request->validate(['words' => ['required', 'string', 'min:2', 'max:600']], ['words.required' => 'Write something first.', 'words.min' => 'Write a little more.'])['words']);
        $person = User::query()->where('is_staff', false)->findOrFail($id);
        $why = $this->talks->whyNot($user, $person);
        $why === null || throw ValidationException::withMessages(['words' => $why]);
        $thread = $talks->between($user, $person, $words) ?? throw ValidationException::withMessages(['words' => 'You cannot write to this person now.']);

        return $request->expectsJson() && ! $request->header('X-Inertia') ? response()->json(['thread' => $thread]) : redirect("/messages/{$thread}");
    }

    /** Whether people may write to me first. Conversations that are there already go on. */
    public function choose(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $isOpen = (bool) $request->validate(['open' => ['required', 'boolean']])['open'];
        $isOpen ? DB::table('chat_closed')->where('user_id', $user->id)->delete() : DB::table('chat_closed')->insertOrIgnore(['user_id' => $user->id, 'created_at' => now()]);

        return back()->with('message', $isOpen ? 'People may write to you.' : 'Nobody new can write to you now.');
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function cards(User $user, array $ids): array
    {
        $faces = $this->faces->of($ids);
        // Two people with one name: the agency, or the day they joined, says who is who.
        $twice = array_filter(array_count_values(array_map(fn (array $one): string => mb_strtolower(trim($one['name'])), $faces)), fn (int $times): bool => $times > 1);
        $since = User::query()->whereKey($ids)->pluck('created_at', 'id');
        $codes = User::query()->whereKey($ids)->pluck('share_code', 'id');
        $where = [];

        foreach ($faces as $id => $face) {
            $agencies = $this->agencies->names($this->agencies->of($id));
            $where[$id] = $agencies !== [] ? implode(', ', $agencies) : (isset($twice[mb_strtolower(trim($face['name']))]) && $since[$id] !== null ? 'joined '.$since[$id]->setTimezone('Australia/Melbourne')->format('j M Y') : null);
        }

        $threads = $this->talks->with($user->id, $ids);

        return array_map(fn (int $id): array => ['id' => $id, 'name' => $faces[$id]['name'], 'label' => implode(', ', array_unique(array_filter([$faces[$id]['label'], $where[$id] ?? null, isset($codes[$id]) ? "member {$codes[$id]}" : null]))), 'photo' => $faces[$id]['photo'], 'thread' => $threads[$id] ?? null], array_values(array_filter($ids, fn (int $id): bool => isset($faces[$id]))));
    }
}
