<?php

declare(strict_types=1);

namespace App\Modules\Social;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SocialController
{
    private const NAMES = ['meta' => 'Facebook', 'linkedin' => 'LinkedIn'];

    public function __construct(private Poster $poster, private Meta $meta, private LinkedIn $linkedIn, private Audit $audit) {}

    public function index(#[CurrentUser] User $user): Response
    {
        return Inertia::render('social/index', [
            'doors' => $this->poster->doors(), 'accounts' => Account::query()->where('user_id', $user->id)->orderBy('place')->orderBy('name')->get()->map(fn (Account $one): array => ['id' => $one->id, 'place' => $one->place, 'name' => $one->name, 'isBroken' => $one->isBroken(), 'endsAt' => $one->ends_at?->toIso8601String()]),
            'posts' => SocialPost::query()->where('user_id', $user->id)->latest('id')->limit(30)->get()->map(self::line(...)),
            'numbers' => ['week' => SocialPost::query()->where(['user_id' => $user->id, 'state' => 'done'])->where('created_at', '>', now()->subDays(7))->count(), 'all' => SocialPost::query()->where(['user_id' => $user->id, 'state' => 'done'])->count(), 'failed' => SocialPost::query()->where(['user_id' => $user->id, 'state' => 'failed'])->where('created_at', '>', now()->subDays(7))->count()],
        ]);
    }

    public function connect(Request $request, string $door): RedirectResponse
    {
        abort_unless($this->poster->doors()[$door] ?? false, 404);
        $request->session()->put("social.{$door}", $state = Str::random(40));

        return redirect()->away($this->door($door)->address($state));
    }

    public function back(#[CurrentUser] User $user, Request $request, string $door): RedirectResponse
    {
        $state = $request->session()->pull("social.{$door}");
        $code = $request->query('code');
        $name = self::NAMES[$door];

        // Someone else's link could put their account here. So only an answer to our own question counts.
        if (! is_string($state) || ! hash_equals($state, (string) $request->query('state')) || ! is_string($code)) {
            return redirect('/social')->with('message', "{$name} was not connected. Please try again.");
        }

        try {
            $found = $this->door($door)->connect($code);
        } catch (Refused $no) {
            return redirect('/social')->with('message', $no->getMessage());
        } catch (ConnectionException) {
            return redirect('/social')->with('message', "{$name} does not answer now. Please try again later.");
        }

        foreach ($found as $one) {
            Account::query()->updateOrCreate(['user_id' => $user->id, 'place' => $one['place'], 'external_id' => $one['id']], ['name' => mb_substr($one['name'], 0, 120), 'token' => $one['token'], 'ends_at' => $one['seconds'] === null ? null : now()->addSeconds($one['seconds']), 'broken_at' => null]);
        }

        $this->audit->record('social.connected', "user:{$user->id}", after: ['places' => array_column($found, 'place')]);

        return redirect('/social')->with('message', count($found) === 1 ? "{$found[0]['name']} is connected." : count($found).' accounts are connected.');
    }

    public function drop(#[CurrentUser] User $user, int $id): RedirectResponse
    {
        $one = Account::query()->where('user_id', $user->id)->findOrFail($id);
        $one->delete();
        $this->audit->record('social.dropped', "user:{$user->id}", after: ['place' => $one->place]);

        return back()->with('message', "{$one->name} is not connected any more. We forgot its key.");
    }

    /** How the posts of one press are doing. */
    public function state(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:20'], 'ids.*' => ['integer']])['ids'];

        return response()->json(SocialPost::query()->where('user_id', $user->id)->whereKey($ids)->orderBy('id')->get()->map(self::line(...)));
    }

    private function door(string $door): Door
    {
        return $door === 'meta' ? $this->meta : $this->linkedIn;
    }

    /** @return array<string, mixed> */
    private static function line(SocialPost $one): array
    {
        return ['id' => $one->id, 'place' => $one->place, 'name' => $one->name, 'title' => $one->title, 'state' => $one->state, 'why' => $one->why, 'address' => $one->address, 'at' => $one->created_at->toIso8601String()];
    }
}
