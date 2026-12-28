<?php

declare(strict_types=1);

namespace App\Modules\Moments;

use App\Models\User;
use App\Modules\Sharing\Contracts\Post;
use App\Modules\Sharing\Contracts\ShareLinks;
use App\Modules\Sharing\Contracts\Studio;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final readonly class MomentsController
{
    /** Hours between two pop-ups. */
    private const QUIET = 3;

    public function __construct(private Cards $cards, private ShareLinks $links, private Studio $studio, private Features $features) {}

    public function index(#[CurrentUser] User $user): Response
    {
        $off = Choices::off($user->id);
        $list = [];

        foreach (Moment::query()->where('user_id', $user->id)->orderByDesc('id')->limit(60)->get() as $one) {
            $card = $this->cards->of($one);
            $card === null || $list[] = $this->line($one, $card);
        }

        return Inertia::render('moments/index', ['moments' => $list, 'kinds' => array_map(fn (Kind $one): array => ['key' => $one->value, 'label' => $one->label(), 'on' => ! in_array($one->value, $off, true)], Kind::cases())]);
    }

    /** @return array<string, mixed>|null the next one to tell this member about */
    public function next(User $user): ?array
    {
        // Good news one at a time. The rest waits on the page, and the next one comes later.
        if (Moment::query()->where('user_id', $user->id)->where('seen_at', '>=', now()->subHours(self::QUIET))->exists()) {
            return null;
        }

        foreach (Moment::query()->where('user_id', $user->id)->whereNull('seen_at')->where('created_at', '>=', now()->subDays(14))->orderByDesc('id')->limit(5)->get() as $one) {
            $card = $this->cards->of($one);

            if ($card !== null) {
                return $this->line($one, $card);
            }
        }

        return null;
    }

    public function fresh(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json(['moment' => $this->next($user)]);
    }

    public function seen(#[CurrentUser] User $user, int $id): JsonResponse
    {
        $this->find($user, $id)->update(['seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function choose(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        Choices::keep($user->id, array_values($request->validate(['off' => ['present', 'array', 'max:20'], 'off.*' => [Rule::enum(Kind::class)]])['off']));

        return back()->with('message', 'Saved.');
    }

    /** Yes or no to the full address. It counts for every card of this home, also for cards that others have. */
    public function address(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $one = $this->find($user, $id);
        $may = (bool) $request->validate(['may' => ['required', 'boolean']])['may'];
        abort_unless($this->cards->mayAsk($one), 403);
        DB::table('moment_homes')->updateOrInsert(['listing_id' => $one->listing_id], ['may_address' => $may, 'said_by' => $user->id, 'said_as' => $one->part, 'said_at' => now()]);
        $audit->record('moment.address', "listing:{$one->listing_id}", after: ['may' => $may, 'as' => $one->part]);

        return back()->with('message', $may ? 'The address is on the cards now.' : 'The cards say only the suburb.');
    }

    /** Everything for one post, in the same form as for a home. */
    public function kit(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        $one = $this->find($user, $id);
        [$card, $made] = $this->made($user, $request, $one);
        $one->update(['shared_at' => $one->shared_at ?? now(), 'seen_at' => $one->seen_at ?? now()]);

        return response()->json([...$made, 'title' => $card['title'], 'tag' => $card['post']->tag, 'texts' => $card['texts'], 'social' => null, 'card' => null,
            'posts' => $this->studio->words($card['title'], $card['texts']['facebook'], '', '', [], ['AustralianProperty'], $made['ad'], $user->name), 'reel' => $this->features->enabled('sharing.reels', $user), 'ai' => ['on' => false, 'left' => 0, 'costs' => (object) []],
            'pictures' => array_map(fn (string $shape): string => URL::temporarySignedRoute('moment.picture', now()->addDay(), array_filter(['id' => $one->id, 'shape' => $shape, 'ad' => $made['ad'] === null ? null : 1])), array_combine($shapes = ['square', 'story', 'wide'], $shapes))]);
    }

    public function reel(#[CurrentUser] User $user, Request $request, int $id): JsonResponse
    {
        [$card, $made] = $this->made($user, $request, $this->find($user, $id));

        return response()->json($this->studio->reel($user, $card['post'], $made['link']));
    }

    public function picture(Request $request, int $id): HttpResponse
    {
        $shape = (string) $request->query('shape');
        $card = $this->cards->of(Moment::query()->findOrFail($id), $request->boolean('ad'));
        abort_if($card === null || ! in_array($shape, ['square', 'story', 'wide'], true), 404);

        return response($this->studio->picture($card['post'], $shape), 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => "inline; filename=\"moment-{$id}-{$shape}.jpg\"", 'Cache-Control' => 'private, max-age=600']);
    }

    /** @return array{array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: array{may: bool|null, asks: string|null}|null}, array{link: string, ad: string|null, for: int|null, groups: list<array{id: int, name: string}>}} */
    private function made(User $user, Request $request, Moment $one): array
    {
        $plain = $this->cards->of($one) ?? abort(404);
        $for = $request->validate(['for' => ['nullable', 'integer']])['for'] ?? null;
        $made = $this->links->make($user, $plain['path'], mb_substr($plain['name'], 0, 160), $for === null ? null : (int) $for);

        return [$made['ad'] === null ? $plain : ($this->cards->of($one, true) ?? $plain), $made];
    }

    /**
     * @param  array{title: string, words: string, path: string, name: string, post: Post, texts: array{facebook: string, instagram: string, text: string}, address: array{may: bool|null, asks: string|null}|null}  $card
     * @return array<string, mixed>
     */
    private function line(Moment $one, array $card): array
    {
        return ['id' => $one->id, 'kind' => $one->kind->value, 'tag' => $one->kind->tag(), 'title' => $card['title'], 'words' => $card['words'], 'path' => $card['path'], 'address' => $card['address'], 'isShared' => $one->shared_at !== null, 'at' => $one->created_at->toIso8601String(), 'photo' => URL::temporarySignedRoute('moment.picture', now()->addDay(), ['id' => $one->id, 'shape' => 'square'])];
    }

    private function find(User $user, int $id): Moment
    {
        return Moment::query()->where('user_id', $user->id)->findOrFail($id);
    }
}
